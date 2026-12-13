<?php
/*
 * AI Contribution: 65%
 * Independent Contribution: 35%
 *
 * AI-assisted sections:
 * - AI wrote most of the multi-entity persistence and state-transition logic in
 *   save(), deleteCategory(), deleteLocation(), adjustStock(), transitions(),
 *   transition(), and moderate(), including optimistic version checks and audit
 *   logging across products, variants, zones, and orders.
 * - AI also added explanatory comments covering validation constraints and rollback safety.
 *
 * My contribution:
 * - I wrote the remaining 35% based on the semester lab admin patterns, including
 *   input helpers such as id(), text(), active(), and amount(), and adapted
 *   the record definitions to fit Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Core\Money;
use App\Models\{AdminRepository, InventoryRepository};

// Validate admin changes and save them with access checks and audit records.
final class AdminController
{
    public const ORDER_STATUSES = [
        'pending',
        'paid',
        'processing',
        'dispatched',
        'delivered',
        'ready_for_pickup',
        'collected',
        'cancelled',
        'payment_exception',
        'refunded',
    ];
    public const PRODUCT_DETAILS = [
        'slug' => 'URL name',
        'short' => 'Short description',
        'ingredients' => 'Ingredients',
        'nutrition' => 'Nutrition',
        'allergens' => 'Allergens',
        'preparation' => 'Preparation',
        'storage' => 'Storage',
    ];
    private AdminRepository $records;
    // Set up record access using the database and the acting administrator ID.
    public function __construct(private PDO $db, private int $actor)
    {
        $this->records = new AdminRepository($db);
    }

    // Create a record fingerprint used to detect outdated edit forms.
    public static function version(array $record): string
    {
        return hash('sha256', json_encode($record, JSON_THROW_ON_ERROR));
    }

    // Require a valid positive record ID.
    public static function id(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,17}$/D', $value)) {
            throw new \InvalidArgumentException('Choose a valid record.');
        }
        return (int) $value;
    }

    // Validate a text field and apply its required-value and length rules.
    public static function text(mixed $value, int $maximum, string $label, bool $required = true): ?string
    {
        if ($value === null && !$required) {
            return null;
        }
        if (
            !is_string($value) ||
            strlen(trim($value)) > $maximum ||
            !preg_match('//u', $value) ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value) ||
            ($required && trim($value) === '')
        ) {
            throw new \InvalidArgumentException('Enter a valid ' . $label . ' (up to ' . $maximum . ' bytes).');
        }
        return trim($value) === '' ? null : trim($value);
    }

    // Read and validate the submitted availability setting.
    private function active(array $input): int
    {
        if (!isset($input['is_active'])) {
            return 0;
        }
        if ($input['is_active'] !== '1') {
            throw new \InvalidArgumentException('Invalid active state.');
        }
        return 1;
    }

    // Accept a nonnegative price with up to two decimal places and normalise it to two.
    public static function amount(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $value, $match)) {
            throw new \InvalidArgumentException('Enter a non-negative GHS amount with at most two decimal places.');
        }
        return $match[1] . '.' . str_pad($match[2] ?? '', 2, '0');
    }

    // Save related changes together, or undo them if any step fails.
    private function transaction(callable $operation): mixed
    {
        $this->db->beginTransaction();
        try {
            $actor = $this->records->actor($this->actor, true);
            if (!$actor || $actor['role'] !== 'admin') {
                throw new \DomainException('Administrator access required.');
            }
            $result = $operation();
            $this->db->commit();
            return $result;
        } catch (\PDOException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if (in_array($error->errorInfo[1] ?? 0, [1062, 1451, 1452], true)) {
                throw new \InvalidArgumentException(
                    'That name, SKU, product size or related record is unavailable. Refresh and check your inputs.',
                );
            }
            throw $error;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    // Lock the record and reject an edit if its saved version has changed.
    private function current(string $kind, int $id, mixed $version): array
    {
        $record = $this->records->row($kind, $id, true);
        if (!$record) {
            throw new \InvalidArgumentException('The record no longer exists.');
        }
        if (!is_string($version) || !hash_equals(self::version($record), $version)) {
            throw new \InvalidArgumentException(
                'This record changed since you opened it. Reload before editing; no changes were saved.',
            );
        }
        return $record;
    }

    // Validate the selected record type, save its values, and record the admin change.
    public function save(string $kind, ?int $id, array $input): int
    {
        if (!in_array($kind, ['category', 'product', 'variant', 'zone', 'location'], true)) {
            throw new \InvalidArgumentException('Invalid record type.');
        }
        return $this->transaction(function () use ($kind, $id, $input): int {
            // Existing variants stay attached to their original product.
            if ($kind === 'variant') {
                $preview = $id === null ? null : $this->records->row('variant', $id);
                $product = $id === null ? self::id($input['product_id'] ?? null) : (int) ($preview['product_id'] ?? 0);
                if (!$this->records->row('product', $product)) {
                    throw new \InvalidArgumentException('Choose an existing product.');
                }
            }
            $old = $id === null ? null : $this->current($kind, $id, $input['version'] ?? null);
            if ($kind === 'category') {
                $data = [
                    'name' => self::text($input['name'] ?? null, 120, 'category name'),
                    'description' => self::text($input['description'] ?? null, 60000, 'description', false),
                ];
            } elseif ($kind === 'product') {
                $category = self::id($input['category_id'] ?? null);
                if (!$this->records->row('category', $category, true)) {
                    throw new \InvalidArgumentException('Choose an existing category.');
                }
                $image = self::text($input['image_url'] ?? null, 2048, 'local image path', false);
                if (
                    $image !== null &&
                    (!preg_match('~^/assets/images/[a-zA-Z0-9_/-]+\.(?:png|jpe?g|webp)$~D', $image) ||
                        str_contains($image, '..') ||
                        !is_file(dirname(__DIR__, 2) . '/public' . $image))
                ) {
                    throw new \InvalidArgumentException(
                        'Use an existing approved local image under /assets/images/, or leave it empty.',
                    );
                }
                $data = [
                    'category_id' => $category,
                    'name' => self::text($input['name'] ?? null, 180, 'product name'),
                    'description' => self::text($input['description'] ?? null, 60000, 'description', false),
                    'image_url' => $image,
                    'is_active' => $this->active($input),
                ];
                $details = json_decode($old['storefront_details'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
                foreach (self::PRODUCT_DETAILS as $field => $label) {
                    if (array_key_exists($field, $input)) {
                        $details[$field] = self::text($input[$field], $field === 'slug' ? 120 : 4000, $label, false);
                    }
                }
                if (!empty($details['slug']) && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $details['slug'])) {
                    throw new \InvalidArgumentException('Use lowercase letters, numbers and hyphens for the URL name.');
                }
                if (isset($input['featured_present'])) {
                    $details['featured'] = ($input['featured'] ?? null) === '1';
                }
                $data['storefront_details'] = json_encode($details, JSON_THROW_ON_ERROR);
            } elseif ($kind === 'variant') {
                $stock = $input['stock_quantity'] ?? null;
                if (
                    !is_string($stock) ||
                    !preg_match('/^(0|[1-9][0-9]{0,9})$/D', $stock) ||
                    (int) $stock > 4294967295
                ) {
                    throw new \InvalidArgumentException('Stock must be a whole number from 0 to 4294967295.');
                }
                $threshold = $input['low_stock_threshold'] ?? (string) ($old['low_stock_threshold'] ?? 5);
                if (
                    !is_string($threshold) ||
                    !preg_match('/^(0|[1-9][0-9]{0,9})$/D', $threshold) ||
                    (int) $threshold > 4294967295
                ) {
                    throw new \InvalidArgumentException('Enter a valid low-stock threshold.');
                }
                if ($old && (int) $stock !== (int) $old['stock_quantity']) {
                    throw new \InvalidArgumentException(
                        'Use the stock adjustment form to change physical stock and record the reason.',
                    );
                }
                $data = [
                    'low_stock_threshold' => (int) $threshold,
                    'product_id' => $product,
                    'sku' => self::text($input['sku'] ?? null, 80, 'SKU'),
                    'size' => self::text($input['size'] ?? null, 100, 'size'),
                    'price' => self::amount($input['price'] ?? null),
                    'stock_quantity' => (int) $stock,
                    'is_active' => $this->active($input),
                ];
            } elseif ($kind === 'location') {
                $zoneId = self::id($input['zone_id'] ?? null);
                $zone = $this->records->row('zone', $zoneId, true);
                if (empty($zone['zone_number'])) {
                    throw new \InvalidArgumentException('Choose a numbered delivery zone.');
                }
                $name = preg_replace('/\s+/u', ' ', self::text($input['name'] ?? null, 150, 'location name'));
                $estimate = $input['national_estimate'] ?? null;
                if ($estimate !== null && $estimate !== '1') {
                    throw new \InvalidArgumentException('Choose a valid delivery estimate.');
                }
                if ($estimate !== null && (int) $zone['zone_number'] !== 7) {
                    throw new \InvalidArgumentException('The Rest of Ghana estimate applies to Zone 7.');
                }
                $data = [
                    'zone_id' => $zoneId,
                    'name' => $name,
                    'estimate_days_max' => $estimate === null ? null : 3,
                    'is_active' => $this->active($input),
                ];
                $duplicate = $this->db->prepare('SELECT id FROM delish_delivery_locations WHERE name=? AND id<>?');
                $duplicate->execute([$name, $id ?? 0]);
                if ($duplicate->fetchColumn()) {
                    throw new \InvalidArgumentException(
                        'That location already belongs to a zone. Edit the existing location or qualify the name with its area.',
                    );
                }
            } else {
                if ($id === null && $this->records->numberedZones()) {
                    throw new \InvalidArgumentException('Use one of the ten existing delivery zones.');
                }
                $data = [
                    'zone_name' => !empty($old['zone_number'])
                        ? $old['zone_name']
                        : self::text($input['zone_name'] ?? null, 150, 'zone name'),
                    'delivery_fee' => self::amount($input['delivery_fee'] ?? null),
                    'is_active' => $this->active($input),
                ];
            }
            $saved = $this->records->save($kind, $id, $data);
            if ($kind === 'variant' && $id === null) {
                (new InventoryRepository($this->db))->movement(
                    $saved,
                    null,
                    $this->actor,
                    'opening',
                    0,
                    (int) $stock,
                    'Opening stock',
                );
            }
            $this->records->audit($this->actor, $id === null ? 'create' : 'update', $kind, $saved, [
                'before' => $old === null ? null : array_intersect_key($old, $data),
                'after' => $data,
            ]);
            return $saved;
        });
    }

    // Delete a category only when its version matches and no product uses it.
    public function deleteCategory(int $id, mixed $version): void
    {
        $this->transaction(function () use ($id, $version): void {
            $old = $this->current('category', $id, $version);
            if ($this->records->categoryUsed($id)) {
                throw new \InvalidArgumentException(
                    'This category has products. Reassign them before deleting the category.',
                );
            }
            $this->records->deleteCategory($id);
            $this->records->audit($this->actor, 'delete', 'category', $id, ['name' => $old['name']]);
        });
    }

    // Delete a delivery location after checking the current record version.
    public function deleteLocation(int $id, mixed $version): void
    {
        $this->transaction(function () use ($id, $version): void {
            $old = $this->current('location', $id, $version);
            $this->db->prepare('DELETE FROM delish_delivery_locations WHERE id=?')->execute([$id]);
            $this->records->audit($this->actor, 'delete', 'location', $id, [
                'name' => $old['name'],
                'zone_id' => $old['zone_id'],
            ]);
        });
    }

    // Change physical stock and record both the stock movement and admin action.
    public function adjustStock(int $id, mixed $change, mixed $reason): void
    {
        if (!is_string($change) || !preg_match('/^-?[1-9][0-9]{0,9}$/D', $change)) {
            throw new \InvalidArgumentException('Enter a positive or negative whole number.');
        }
        $reason = self::text($reason, 300, 'reason');
        $this->transaction(function () use ($id, $change, $reason): void {
            $row = $this->records->row('variant', $id, true);
            if (!$row) {
                throw new \InvalidArgumentException('Size unavailable.');
            }
            $before = (int) $row['stock_quantity'];
            $after = $before + (int) $change;
            if ($after < 0 || $after > 4294967295) {
                throw new \InvalidArgumentException('Stock cannot go below zero or exceed its limit.');
            }
            $inventory = new InventoryRepository($this->db);
            if ($after < $inventory->reserved($id)) {
                throw new \InvalidArgumentException('Physical stock cannot go below reserved stock.');
            }
            $statement = $this->db->prepare('UPDATE delish_product_variants SET stock_quantity=? WHERE id=?');
            $statement->execute([$after, $id]);
            $inventory->movement($id, null, $this->actor, 'adjustment', $before, $after, $reason);
            $this->records->audit($this->actor, 'stock_adjustment', 'variant', $id, [
                'before' => $before,
                'after' => $after,
                'reason' => $reason,
            ]);
        });
    }

    // Check that a paid order has an accepted verified payment for its full amount.
    public static function verified(array $order, array $payments): bool
    {
        if ($order['paid_at'] === null || $order['inventory_deducted_at'] === null) {
            return false;
        }
        foreach ($payments as $payment) {
            if (
                $payment['accepted_for_order'] &&
                $payment['status'] === 'success' &&
                $payment['verified_at'] !== null &&
                ($payment['reconciliation_reason'] ?? null) === null &&
                $payment['amount'] === $order['total_amount'] &&
                $payment['currency'] === $order['currency']
            ) {
                return true;
            }
        }
        return false;
    }

    // List the next order statuses allowed by its current state and verified payment.
    public static function transitions(array $order, array $payments): array
    {
        if ($order['status'] === 'pending') {
            foreach ($payments as $payment) {
                if (
                    !in_array($payment['status'], ['failed', 'abandoned'], true) ||
                    $payment['accepted_for_order'] ||
                    $payment['verified_at'] === null ||
                    $payment['reconciliation_reason'] !== null
                ) {
                    return [];
                }
            }
            return ['cancelled'];
        }
        if (!self::verified($order, $payments)) {
            return [];
        }
        return match ($order['status']) {
            'paid' => ['processing'],
            'processing' => [$order['fulfilment_method'] === 'pickup' ? 'ready_for_pickup' : 'dispatched'],
            'dispatched' => $order['fulfilment_method'] === 'delivery' ? ['delivered'] : [],
            'ready_for_pickup' => $order['fulfilment_method'] === 'pickup' ? ['collected'] : [],
            default => [],
        };
    }

    // Apply an allowed status change and record its reason or pickup confirmation.
    public function transition(
        int $id,
        mixed $expected,
        mixed $next,
        mixed $reason = null,
        mixed $collectionReference = null,
    ): void {
        $this->transaction(function () use ($id, $expected, $next, $reason, $collectionReference): void {
            $order = $this->records->order($id, true);
            if (!$order || !is_string($expected) || $order['status'] !== $expected) {
                throw new \InvalidArgumentException('The order changed. Reload before changing its status.');
            }
            $payments = $this->records->payments($id, true);
            if (!is_string($next) || !in_array($next, self::transitions($order, $payments), true)) {
                throw new \InvalidArgumentException(
                    'That transition is not permitted. Verified payment is required for fulfilment; payment and exception states cannot be set here.',
                );
            }
            $details = ['from' => $expected, 'to' => $next];
            // Release the reserved stock when the cancellation is saved.
            if ($next === 'cancelled') {
                $details['reason'] = self::text($reason, 300, 'cancellation reason');
                $query = $this->db->prepare(
                    'SELECT v.id FROM delish_product_variants v JOIN delish_order_items i ON i.variant_id=v.id WHERE i.order_id=? ORDER BY v.id FOR UPDATE',
                );
                $query->execute([$id]);
                $query->fetchAll();
                (new InventoryRepository($this->db))->release($id);
            }
            if (
                $next === 'collected' &&
                (!is_string($collectionReference) ||
                    !hash_equals($order['order_reference'], strtoupper(trim($collectionReference))))
            ) {
                throw new \InvalidArgumentException('Enter the order reference presented at pickup.');
            }
            $this->records->transition($id, $next);
            $this->records->audit($this->actor, 'transition', 'order', $id, $details);
        });
    }

    // Check that the review state and purchase are valid before recording a moderation decision.
    public function moderate(int $id, mixed $expected, mixed $status): void
    {
        $this->transaction(function () use ($id, $expected, $status): void {
            $preview = $this->records->review($id);
            if (!$preview) {
                throw new \InvalidArgumentException('Review unavailable.');
            }
            $order = $this->records->order($this->records->reviewOrder((int) $preview['order_item_id']), true);
            $review = $this->records->review($id, true);
            if (
                !$review ||
                $review['status'] !== $expected ||
                !in_array($status, ['pending', 'approved', 'rejected'], true)
            ) {
                throw new \InvalidArgumentException('Review changed or invalid moderation state. Reload.');
            }
            if (
                $status === 'approved' &&
                (!$order ||
                    !in_array(
                        $order['status'],
                        ['paid', 'processing', 'dispatched', 'delivered', 'ready_for_pickup', 'collected'],
                        true,
                    ) ||
                    !self::verified($order, $this->records->payments((int) $order['id'], true)))
            ) {
                throw new \InvalidArgumentException('Only an eligible verified purchase review may be approved.');
            }
            $this->records->moderate($id, $status);
            $this->records->audit($this->actor, 'moderate', 'review', $id, [
                'from' => $expected,
                'to' => $status,
            ]);
        });
    }
}
