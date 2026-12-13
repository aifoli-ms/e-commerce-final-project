<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped implement lockTargets() and apply() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 70%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Models\{CartRepository, OrderCartRepository};

// Remove purchased cart quantities after an order has an accepted payment.
final class CartReconciliationService
{
    private OrderCartRepository $orders;
    private CartRepository $carts;
    // Keep the database connection used by this class.
    public function __construct(private PDO $db)
    {
        $this->orders = new OrderCartRepository($db);
        $this->carts = new CartRepository($db);
    }

    // Lock the customer accounts and carts involved before changing their quantities.
    public function lockTargets(int $order): void
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('Cart locks require a transaction.');
        }
        $targets = $this->orders->targets($order);
        $users = [];
        foreach ($targets as $target) {
            if ($target['user_id'] !== null) {
                $users[(int) $target['user_id']] = true;
            }
        }
        ksort($users, SORT_NUMERIC);
        foreach (array_keys($users) as $user) {
            $this->carts->lockUser($user);
        }
        foreach ($targets as $target) {
            $this->orders->lockCart((int) $target['id']);
        }
        // Crosscheck the cart after locking it. Signing in can move items to another cart during payment.
        if ($targets !== $this->orders->targets($order, true)) {
            throw new \App\Core\RetryTransactionException('Cart lineage changed; retry finalization transaction.');
        }
    }

    // Run this in the same transaction that marks the order as paid.
    public function apply(int $order): bool
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('Cart reconciliation requires the finalization transaction.');
        }
        $record = $this->orders->order($order);
        if (
            !$record ||
            !in_array(
                $record['status'],
                ['paid', 'processing', 'dispatched', 'delivered', 'ready_for_pickup', 'collected'],
                true,
            ) ||
            $record['paid_at'] === null ||
            $record['inventory_deducted_at'] === null ||
            !$this->orders->accepted($order)
        ) {
            return false;
        }
        if ($record['cart_reconciled_at'] !== null) {
            return true;
        }
        $this->lockTargets($order);
        // Remove only the quantities covered by this order so newer additions stay in the cart.
        foreach ($this->orders->allocations($order) as $allocation) {
            if ($allocation['cart_lot_id'] === null) {
                continue;
            }
            $remaining = max(0, (int) $allocation['remaining'] - (int) $allocation['quantity']);
            $this->orders->consume((int) $allocation['cart_lot_id'], $remaining);
            $this->orders->sync((int) $allocation['cart_id'], (int) $allocation['variant_id']);
        }
        $this->orders->completed($order);
        return true;
    }
}
