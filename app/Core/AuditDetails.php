<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this core utility, helping write action(), label(), fromJson(), and snapshot()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 70%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Turn stored audit details into labels and readable changes for admin pages.
final class AuditDetails
{
    // Convert a stored action name into a readable description.
    public static function action(string $action): string
    {
        return match ($action) {
            'create' => 'Created',
            'update' => 'Updated',
            'delete' => 'Deleted',
            'stock_adjustment' => 'Stock adjustment',
            'transition' => 'Order status changed',
            'moderate' => 'Review status changed',
            'request' => 'Refund requested',
            'close' => 'Refund request closed',
            'verify_refund' => 'Refund verified',
            'draft' => 'Draft saved',
            'publish' => 'Published',
            'unpublish' => 'Unpublished',
            'provision' => 'Administrator created',
            'change_password' => 'Password changed',
            default => self::label($action),
        };
    }

    // Convert a stored field name into a readable label.
    public static function label(string $field): string
    {
        return match ($field) {
            'variant' => 'Product size',
            'zone' => 'Delivery zone',
            'location' => 'Delivery location',
            'storefront_content' => 'Website content',
            'refund_request' => 'Refund request',
            'stock_quantity' => 'Stock quantity',
            'sku' => 'SKU',
            'category_id' => 'Category ID',
            'product_id' => 'Product ID',
            'zone_id' => 'Delivery zone ID',
            'payment_id' => 'Payment ID',
            'refund_id' => 'Refund ID',
            'image_url' => 'Product image',
            'is_active' => 'Availability',
            'short' => 'Short description',
            'slug' => 'Product URL name',
            'featured' => 'Featured on homepage',
            'estimate_days_max' => 'Delivery estimate',
            'saleable_returned' => 'Units returned to stock',
            default => ucfirst(str_replace(['_', '-'], ' ', $field)),
        };
    }

    // Compare stored before and after values and prepare change descriptions.
    public static function fromJson(string $json, string $action): array
    {
        $details = json_decode($json, true);
        if (!is_array($details)) {
            return ['changes' => [], 'notes' => []];
        }

        $before = $details['before'] ?? null;
        $after = $details['after'] ?? null;
        $changes = [];
        if (is_array($after)) {
            $oldFields = self::snapshot(is_array($before) ? $before : []);
            $newFields = self::snapshot($after);
            foreach (array_keys($newFields + $oldFields) as $field) {
                $oldValue = self::value((string) $field, $oldFields[$field] ?? null);
                $newValue = self::value((string) $field, $newFields[$field] ?? null);
                if ($oldValue !== $newValue) {
                    $changes[] = ['label' => self::label((string) $field), 'before' => $oldValue, 'after' => $newValue];
                }
            }
        } elseif ($action === 'stock_adjustment' && $after !== null) {
            $changes[] = [
                'label' => 'Stock quantity',
                'before' => (string) $before . ' units',
                'after' => (string) $after . ' units',
            ];
        } elseif (isset($details['from'], $details['to'])) {
            $changes[] = [
                'label' => 'Status',
                'before' => self::label((string) $details['from']),
                'after' => self::label((string) $details['to']),
            ];
        }

        unset($details['before'], $details['after'], $details['from'], $details['to']);
        $notes = [];
        foreach ($details as $field => $value) {
            $notes[] = ['label' => self::label((string) $field), 'value' => self::value((string) $field, $value)];
        }
        return ['changes' => $changes, 'notes' => $notes];
    }

    // Include product display settings when comparing record snapshots.
    private static function snapshot(array $fields): array
    {
        if (is_string($fields['storefront_details'] ?? null)) {
            $details = json_decode($fields['storefront_details'], true);
            if (is_array($details)) {
                unset($fields['storefront_details']);
                $fields += $details;
            }
        }
        return $fields;
    }

    // Format a stored audit value as readable text, money, or a status.
    private static function value(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'Not set';
        }
        if ($field === 'is_active') {
            return $value ? 'Active' : 'Inactive';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if ($field === 'method' && $value === 'controlled-cli') {
            return 'Command line';
        }
        if ($field === 'section' && is_string($value)) {
            return \App\Models\StorefrontContent::SECTIONS[$value][0] ?? self::label($value);
        }
        if (is_array($value)) {
            $items = [];
            foreach ($value as $key => $item) {
                $label = $field === 'saleable_returned' ? 'Order item #' . $key : self::label((string) $key);
                $items[] = $label . ': ' . self::value((string) $key, $item);
            }
            return $items ? implode("\n", $items) : 'None';
        }
        $text = (string) $value;
        if (
            in_array($field, ['price', 'delivery_fee'], true) &&
            preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $text)
        ) {
            return Money::format($text);
        }
        if ($field === 'estimate_days_max' && $text === '3') {
            return '2–3 working days';
        }
        return $text;
    }
}
