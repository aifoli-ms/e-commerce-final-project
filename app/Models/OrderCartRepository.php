<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI helped draft query(), order(), accepted(), and targets() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 60% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Link paid orders back to the cart quantities purchased at checkout.
final class OrderCartRepository
{
    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Prepare and run a database query with its values passed separately.
    private function query(string $sql, array $values = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($values);
        return $q;
    }

    // Load and lock the order state needed for cart reconciliation.
    public function order(int $id): ?array
    {
        return $this->query(
            'SELECT status,paid_at,inventory_deducted_at,cart_reconciled_at FROM delish_orders WHERE id=? FOR UPDATE',
            [$id],
        )->fetch() ?:
            null;
    }

    // Check that the order has an accepted and verified successful payment.
    public function accepted(int $id): bool
    {
        return (bool) $this->query(
            "SELECT id FROM delish_payments WHERE order_id=? AND accepted_for_order=1 AND status='success' AND verified_at IS NOT NULL AND reconciliation_reason IS NULL FOR UPDATE",
            [$id],
        )->fetch();
    }

    // Find the carts involved in the order, optionally locking them.
    public function targets(int $order, bool $lock = false): array
    {
        return $this->query(
            'SELECT DISTINCT c.id,c.user_id FROM delish_order_cart_allocations a JOIN delish_cart_quantity_lots l ON l.id=a.cart_lot_id JOIN delish_carts c ON c.id=l.cart_id WHERE a.order_id=? ORDER BY c.id' .
                ($lock ? ' FOR UPDATE' : ''),
            [$order],
        )->fetchAll();
    }

    // Lock one cart before consuming its purchased quantities.
    public function lockCart(int $id): void
    {
        $this->query('SELECT id FROM delish_carts WHERE id=? FOR UPDATE', [$id])->fetch();
    }

    // Load the order allocations and any quantity still left in their cart lots.
    public function allocations(int $order): array
    {
        return $this->query(
            'SELECT a.cart_lot_id,a.quantity,l.cart_id,l.variant_id,l.quantity AS remaining FROM delish_order_cart_allocations a LEFT JOIN delish_cart_quantity_lots l ON l.id=a.cart_lot_id WHERE a.order_id=? ORDER BY a.source_lot_id FOR UPDATE',
            [$order],
        )->fetchAll();
    }

    // Reduce a cart lot to its remaining quantity, or remove it when empty.
    public function consume(int $lot, int $remaining): void
    {
        if ($remaining === 0) {
            $this->query('DELETE FROM delish_cart_quantity_lots WHERE id=?', [$lot]);
        } else {
            $this->query('UPDATE delish_cart_quantity_lots SET quantity=? WHERE id=?', [$remaining, $lot]);
        }
    }

    // Recalculate an item's total quantity from its remaining cart lots.
    public function sync(int $cart, int $variant): void
    {
        $quantity = (int) $this->query(
            'SELECT COALESCE(SUM(quantity),0) FROM delish_cart_quantity_lots WHERE cart_id=? AND variant_id=?',
            [$cart, $variant],
        )->fetchColumn();
        if ($quantity === 0) {
            $this->query('DELETE FROM delish_cart_items WHERE cart_id=? AND variant_id=?', [$cart, $variant]);
        } else {
            $this->query('UPDATE delish_cart_items SET quantity=? WHERE cart_id=? AND variant_id=?', [
                $quantity,
                $cart,
                $variant,
            ]);
        }
    }

    // Record that the purchased cart quantities have been reconciled.
    public function completed(int $order): void
    {
        $this->query('UPDATE delish_orders SET cart_reconciled_at=UTC_TIMESTAMP() WHERE id=?', [$order]);
    }
}
