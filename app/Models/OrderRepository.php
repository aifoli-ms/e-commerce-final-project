<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped draft query(), zones(), zone(), and locations() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 70% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Read and save orders, their item snapshots, and delivery options.
final class OrderRepository
{
    private const LOCATIONS_PER_ZONE = 5;

    public const CUSTOMER_FILTERS = [
        '',
        'pending',
        'paid',
        'processing',
        'dispatched',
        'ready_for_pickup',
        'delivered',
        'collected',
        'cancelled',
        'refunded',
        'payment_exception',
    ];
    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Prepare and run a database query with its values passed separately.
    private function query(string $sql, array $values = []): \PDOStatement
    {
        $query = $this->db->prepare($sql);
        $query->execute($values);
        return $query;
    }

    // List active delivery zones that have usable delivery options.
    public function zones(?int $id = null): array
    {
        $sql = 'SELECT z.id,z.zone_name,z.delivery_fee,z.zone_number FROM delish_delivery_zones z
        WHERE z.is_active=1 AND (
            (z.zone_number IS NOT NULL AND EXISTS (SELECT 1 FROM delish_delivery_locations l WHERE l.zone_id=z.id AND l.is_active=1))
            OR (z.zone_number IS NULL AND NOT EXISTS (SELECT 1 FROM delish_delivery_zones named WHERE named.zone_number IS NOT NULL))
        )';
        return $id === null
            ? $this->query($sql . ' ORDER BY z.zone_number,z.zone_name,z.id')->fetchAll()
            : $this->query($sql . ' AND z.id=? FOR UPDATE', [$id])->fetchAll();
    }

    // Find one available delivery zone.
    public function zone(int $id): ?array
    {
        return $this->zones($id)[0] ?? null;
    }

    // Load active delivery locations and their effective delivery fees.
    public function locations(?int $id = null, bool $overridesOnly = false): array
    {
        $sql = 'SELECT l.id,l.name,l.estimate_days_max,z.id AS zone_id,z.zone_name,
            COALESCE(l.delivery_fee_override,z.delivery_fee) AS delivery_fee
            FROM delish_delivery_locations l JOIN delish_delivery_zones z ON z.id=l.zone_id
            WHERE l.is_active=1 AND z.is_active=1 AND z.zone_number IS NOT NULL';
        if ($overridesOnly) {
            $sql .= ' AND l.delivery_fee_override IS NOT NULL';
        }
        if ($id !== null) {
            return $this->query($sql . ' AND l.id=? FOR UPDATE', [$id])->fetch() ?: [];
        }

        // Keep special rates, then fill each zone alphabetically.
        $locations = $this->query(
            $sql .
                "
            ORDER BY (l.delivery_fee_override IS NOT NULL) DESC, l.name, l.id",
        )->fetchAll();
        $counts = [];
        $available = [];
        foreach ($locations as $location) {
            $zone = $location['zone_id'];
            if (($counts[$zone] ?? 0) >= self::LOCATIONS_PER_ZONE) {
                continue;
            }
            $available[] = $location;
            $counts[$zone] = ($counts[$zone] ?? 0) + 1;
        }
        return $available;
    }

    // Find an order already created for a checkout key.
    public function byKey(string $hash): ?array
    {
        return $this->query('SELECT * FROM delish_orders WHERE checkout_key_hash=?', [$hash])->fetch() ?: null;
    }

    // Find an order using its customer-facing reference.
    public function byReference(string $reference): ?array
    {
        return $this->query('SELECT * FROM delish_orders WHERE order_reference=?', [$reference])->fetch() ?: null;
    }

    // Load an order's item snapshots and any related review information.
    public function items(int $order): array
    {
        return $this->query(
            'SELECT i.id,i.product_name,i.variant_size,i.unit_price,i.quantity,i.sku_snapshot,i.line_subtotal,p.image_url,r.status AS review_status
            FROM delish_order_items i JOIN delish_product_variants v ON v.id=i.variant_id JOIN delish_products p ON p.id=v.product_id
            LEFT JOIN delish_reviews r ON r.order_item_id=i.id WHERE i.order_id=? ORDER BY i.id',
            [$order],
        )->fetchAll();
    }

    // Load recorded status changes for the customer order page.
    public function transitionsFor(int $order): array
    {
        return $this->query(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(details,'$.to')) AS status,created_at
            FROM delish_admin_audit_logs WHERE entity='order' AND entity_id=? AND action='transition' ORDER BY id",
            [$order],
        )->fetchAll();
    }

    // Insert a new order using the server-prepared values.
    public function create(array $values): int
    {
        $columns = [
            'user_id',
            'order_reference',
            'customer_name',
            'customer_email',
            'customer_phone',
            'fulfilment_method',
            'delivery_zone_id',
            'delivery_address',
            'subtotal',
            'delivery_fee',
            'total_amount',
            'checkout_key_hash',
            'guest_access_hash',
            'delivery_zone_name',
            'pickup_details',
            'delivery_location_name',
            'fulfilment_estimate',
        ];
        $this->query(
            'INSERT INTO delish_orders(' .
                implode(',', $columns) .
                ') VALUES (' .
                implode(',', array_fill(0, count($columns), '?')) .
                ')',
            array_map(fn($column) => $values[$column] ?? null, $columns),
        );
        return (int) $this->db->lastInsertId();
    }

    // Save the product details, quantity, and price recorded at checkout.
    public function addItem(int $order, array $item): void
    {
        $this->query(
            'INSERT INTO delish_order_items(order_id,variant_id,product_name,variant_size,quantity,unit_price,sku_snapshot) VALUES (?,?,?,?,?,?,?)',
            [
                $order,
                $item['variant_id'],
                $item['name'],
                $item['size'],
                $item['quantity'],
                $item['price'],
                $item['sku'] ?? null,
            ],
        );
    }

    // Link an ordered quantity to the cart quantity lot it came from.
    public function allocate(int $order, array $lot): void
    {
        $this->query(
            'INSERT INTO delish_order_cart_allocations(order_id,source_lot_id,cart_lot_id,quantity) VALUES (?,?,?,?)',
            [$order, $lot['id'], $lot['id'], $lot['quantity']],
        );
    }

    // Load recent orders belonging to one customer.
    public function forUser(int $user): array
    {
        return $this->query(
            'SELECT order_reference,total_amount,status,created_at FROM delish_orders WHERE user_id=? ORDER BY id DESC LIMIT 50',
            [$user],
        )->fetchAll();
    }

    // Load a page of the customer's orders with the requested status filter.
    public function customerOrders(int $user, string $status, int $page): array
    {
        $where = ' WHERE o.user_id=?';
        $params = [$user];
        if ($status !== '') {
            $where .= ' AND o.status=?';
            $params[] = $status;
        }
        $total = (int) $this->query('SELECT COUNT(*) FROM delish_orders o WHERE o.user_id=?', [$user])->fetchColumn();
        $matches =
            $status === ''
                ? $total
                : (int) $this->query('SELECT COUNT(*) FROM delish_orders o' . $where, $params)->fetchColumn();
        $last = max(1, (int) ceil($matches / 10));
        $page = min($page, $last);
        $offset = ($page - 1) * 10;
        $orders = $this->query(
            "SELECT o.order_reference,o.total_amount,o.status,o.created_at,o.fulfilment_method,
            (SELECT p.status FROM delish_payments p WHERE p.order_id=o.id ORDER BY p.accepted_for_order DESC,p.id DESC LIMIT 1) AS payment_status
            FROM delish_orders o" .
                $where .
                " ORDER BY o.created_at DESC,o.id DESC LIMIT 10 OFFSET $offset",
            $params,
        )->fetchAll();
        return compact('orders', 'total', 'page', 'last');
    }
}
