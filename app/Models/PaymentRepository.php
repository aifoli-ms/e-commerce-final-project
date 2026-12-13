<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped draft query(), order(), byReference(), and forOrder() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 70% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Store payment attempts, verified results, and related order and stock updates.
final class PaymentRepository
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

    // Load an order, optionally locking it before a payment update.
    public function order(int $id, bool $lock = false): ?array
    {
        return $this->query('SELECT * FROM delish_orders WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?:
            null;
    }

    // Find a payment attempt using its provider transaction reference.
    public function byReference(string $reference): ?array
    {
        return $this->query('SELECT * FROM delish_payments WHERE transaction_reference=?', [$reference])->fetch() ?:
            null;
    }

    // Load payment attempts for an order, optionally locking their records.
    public function forOrder(int $order, bool $lock = false): array
    {
        return $this->query(
            'SELECT * FROM delish_payments WHERE order_id=? ORDER BY id' . ($lock ? ' FOR UPDATE' : ''),
            [$order],
        )->fetchAll();
    }

    // Record a new payment attempt for the order total.
    public function create(array $order, string $reference): int
    {
        $this->query(
            "INSERT INTO delish_payments(order_id,transaction_reference,amount,currency,initialization_state,initialization_started_at) VALUES (?,?,?,?,'in_progress',UTC_TIMESTAMP())",
            [$order['id'], $reference, $order['total_amount'], $order['currency']],
        );
        return (int) $this->db->lastInsertId();
    }

    // Save the hosted checkout address and mark payment initialization ready.
    public function initialized(int $id, string $url): void
    {
        $this->query("UPDATE delish_payments SET authorization_url=?,initialization_state='ready' WHERE id=?", [
            $url,
            $id,
        ]);
    }

    // Mark initialization as uncertain so it can be checked before retrying.
    public function uncertain(int $id): void
    {
        $this->query(
            "UPDATE delish_payments SET initialization_state='uncertain' WHERE id=? AND initialization_state='in_progress'",
            [$id],
        );
    }

    // Load the variant IDs and quantities needed to fulfil the order.
    public function items(int $order): array
    {
        return $this->query('SELECT variant_id,quantity FROM delish_order_items WHERE order_id=? ORDER BY variant_id', [
            $order,
        ])->fetchAll();
    }

    // Load and lock a variant with its product availability.
    public function variant(int $id): ?array
    {
        return $this->query(
            'SELECT v.id,v.stock_quantity,v.is_active,p.is_active AS product_active FROM delish_product_variants v JOIN delish_products p ON p.id=v.product_id WHERE v.id=? FOR UPDATE',
            [$id],
        )->fetch() ?:
            null;
    }

    // Deduct physical stock only when enough stock remains.
    public function deduct(int $id, int $quantity): void
    {
        $updated = $this->query(
            'UPDATE delish_product_variants SET stock_quantity=stock_quantity-? WHERE id=? AND stock_quantity>=?',
            [$quantity, $id, $quantity],
        );
        if ($updated->rowCount() !== 1) {
            throw new \RuntimeException('Inventory deduction did not update the locked variant.');
        }
    }

    // Save the provider result and the amount and currency that were verified.
    public function observation(
        int $id,
        string $status,
        string $channel,
        ?string $paidAt,
        int $amount,
        string $currency,
        ?string $reason,
    ): void {
        $this->query(
            'UPDATE delish_payments SET status=?,payment_method=?,paid_at=COALESCE(paid_at,?),verified_at=UTC_TIMESTAMP(),provider_amount=?,provider_currency=?,reconciliation_reason=? WHERE id=?',
            [$status, $channel, $paidAt, $amount, $currency, $reason, $id],
        );
    }

    // Record why a payment needs reconciliation or manual review.
    public function reason(int $id, string $reason): void
    {
        $this->query('UPDATE delish_payments SET reconciliation_reason=? WHERE id=?', [$reason, $id]);
    }

    // Mark this payment as the accepted payment for its order.
    public function accept(int $id): void
    {
        $this->query('UPDATE delish_payments SET accepted_for_order=1 WHERE id=?', [$id]);
    }

    // Mark the order paid and record that its inventory was deducted.
    public function paid(int $order, string $paidAt): void
    {
        $this->query(
            "UPDATE delish_orders SET status='paid',paid_at=?,inventory_deducted_at=UTC_TIMESTAMP() WHERE id=?",
            [$paidAt, $order],
        );
    }

    // Mark the order as needing payment review without overwriting unrelated statuses.
    public function exception(int $order, string $paidAt): void
    {
        $this->query(
            "UPDATE delish_orders SET status='payment_exception',paid_at=COALESCE(paid_at,?) WHERE id=? AND status IN ('pending','cancelled')",
            [$paidAt, $order],
        );
    }
}
