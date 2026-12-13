<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped draft query(), reserved(), deadline(), and hold() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 70% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Manage stock reservations and record changes to physical stock.
final class InventoryRepository
{
    public const LOG_PAGE_SIZE = 50;

    // Open holds remain reserved until reconciliation explicitly releases them.
    // This derived SELECT replaces the former database view without extra privileges.
    public const AVAILABILITY_SQL = "SELECT v.id AS variant_id,
        v.stock_quantity AS physical_quantity,
        COALESCE(r.reserved_quantity, 0) AS reserved_quantity,
        GREATEST(CAST(v.stock_quantity AS SIGNED) - COALESCE(r.reserved_quantity, 0), 0) AS available_quantity
        FROM delish_product_variants v
        LEFT JOIN (SELECT variant_id, SUM(quantity) AS reserved_quantity
            FROM delish_inventory_reservations WHERE released_at IS NULL GROUP BY variant_id) r
        ON r.variant_id = v.id";

    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Prepare and run a database query with its values passed separately.
    private function query(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    // Call after locking the variant. Use current reads even if the caller already opened a snapshot.
    public function reserved(int $variant, ?int $excludeOrder = null): int
    {
        $sql = 'SELECT r.quantity FROM delish_inventory_reservations r
            WHERE r.variant_id=? AND r.released_at IS NULL';
        $params = [$variant];
        if ($excludeOrder !== null) {
            $sql .= ' AND r.payment_id NOT IN (SELECT id FROM delish_payments WHERE order_id=?)';
            $params[] = $excludeOrder;
        }
        return (int) array_sum($this->query($sql . ' FOR UPDATE', $params)->fetchAll(PDO::FETCH_COLUMN));
    }

    // Find the earliest active stock-hold expiry for a payment.
    public function deadline(int $payment): ?string
    {
        $value = $this->query(
            'SELECT MIN(expires_at) FROM delish_inventory_reservations WHERE payment_id=? AND released_at IS NULL',
            [$payment],
        )->fetchColumn();
        return is_string($value) ? $value : null;
    }

    // Reserve a quantity of one variant for a payment attempt.
    public function hold(int $payment, int $variant, int $quantity, int $minutes): void
    {
        $this->query(
            'INSERT INTO delish_inventory_reservations(payment_id,variant_id,quantity,expires_at)
            VALUES (?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE))
            ON DUPLICATE KEY UPDATE expires_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE),released_at=NULL',
            [$payment, $variant, $quantity, $minutes, $minutes],
        );
    }

    // Caller holds the order lock and relevant variant locks in ID order.
    public function release(int $order, ?int $payment = null, bool $expiredOnly = false): void
    {
        $sql = 'UPDATE delish_inventory_reservations r JOIN delish_payments p ON p.id=r.payment_id
            SET r.released_at=UTC_TIMESTAMP() WHERE p.order_id=? AND r.released_at IS NULL';
        $params = [$order];
        if ($payment !== null) {
            $sql .= ' AND r.payment_id=?';
            $params[] = $payment;
        }
        if ($expiredOnly) {
            $sql .= ' AND r.expires_at<=UTC_TIMESTAMP()';
        }
        $this->query($sql, $params);
    }

    // Find payments with stock holds that have expired.
    public function due(int $afterPayment = 0): array
    {
        return $this->query(
            'SELECT p.id,p.transaction_reference FROM delish_inventory_reservations r
            JOIN delish_payments p ON p.id=r.payment_id
            WHERE r.released_at IS NULL AND r.expires_at<=UTC_TIMESTAMP() AND p.id>?
            GROUP BY p.id,p.transaction_reference ORDER BY p.id LIMIT 50',
            [$afterPayment],
        )->fetchAll();
    }

    // Record a physical stock change with its before and after quantities and reason.
    public function movement(
        int $variant,
        ?int $order,
        ?int $actor,
        string $kind,
        int $before,
        int $after,
        string $reason,
    ): void {
        $this->query(
            'INSERT INTO delish_inventory_movements(variant_id,order_id,actor_id,kind,before_quantity,after_quantity,reason)
            VALUES (?,?,?,?,?,?,?)',
            [$variant, $order, $actor, $kind, $before, $after, $reason],
        );
        $this->query('UPDATE delish_product_variants SET inventory_updated_at=UTC_TIMESTAMP() WHERE id=?', [$variant]);
    }

    // Load a page of recorded stock changes, optionally for one variant.
    public function history(?int $variant, int $page): array
    {
        $offset = ($page - 1) * self::LOG_PAGE_SIZE;
        $limit = self::LOG_PAGE_SIZE + 1;
        return $this->query(
            "SELECT m.*,v.sku,p.name,o.order_reference,u.first_name AS actor
            FROM delish_inventory_movements m JOIN delish_product_variants v ON v.id=m.variant_id JOIN delish_products p ON p.id=v.product_id
            LEFT JOIN delish_orders o ON o.id=m.order_id LEFT JOIN delish_users u ON u.id=m.actor_id
            WHERE (? IS NULL OR m.variant_id=?) ORDER BY m.id DESC LIMIT $limit OFFSET $offset",
            [$variant, $variant],
        )->fetchAll();
    }

    // Load a page of stock reservations and their payment information.
    public function holds(int $page = 1): array
    {
        $offset = ($page - 1) * self::LOG_PAGE_SIZE;
        $limit = self::LOG_PAGE_SIZE + 1;
        return $this->query(
            "SELECT o.id AS order_id,o.order_reference,p.transaction_reference,v.sku,r.quantity,r.expires_at,
            r.expires_at<=UTC_TIMESTAMP() AS expired
            FROM delish_inventory_reservations r JOIN delish_payments p ON p.id=r.payment_id JOIN delish_orders o ON o.id=p.order_id
            JOIN delish_product_variants v ON v.id=r.variant_id WHERE r.released_at IS NULL
            ORDER BY r.expires_at,r.payment_id,r.variant_id LIMIT $limit OFFSET $offset",
        )->fetchAll();
    }
}
