<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this controller, focusing on order(), byReference(), forOrder(), and create()
 *   and consistent inline documentation.
 *
 * My contribution:
 * - I handled the other 65%, building on the semester lab patterns and
 *   tailoring data flow and validation for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class PaymentRecordsController
{
    private \App\Models\PaymentRepository $model;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\PaymentRepository($db);
    }

    // Load an order, optionally locking it before a payment update.
    public function order(int $id, bool $lock = false): ?array
    {
        return $this->model->order($id, $lock);
    }

    // Find a payment attempt using its provider transaction reference.
    public function byReference(string $reference): ?array
    {
        return $this->model->byReference($reference);
    }

    // Load payment attempts for an order, optionally locking their records.
    public function forOrder(int $order, bool $lock = false): array
    {
        return $this->model->forOrder($order, $lock);
    }

    // Record a new payment attempt for the order total.
    public function create(array $order, string $reference): int
    {
        return $this->model->create($order, $reference);
    }

    // Save the hosted checkout address and mark payment initialization ready.
    public function initialized(int $id, string $url): void
    {
        $this->model->initialized($id, $url);
    }

    // Mark initialization as uncertain so it can be checked before retrying.
    public function uncertain(int $id): void
    {
        $this->model->uncertain($id);
    }

    // Load the variant IDs and quantities needed to fulfil the order.
    public function items(int $order): array
    {
        return $this->model->items($order);
    }

    // Load and lock a variant with its product availability.
    public function variant(int $id): ?array
    {
        return $this->model->variant($id);
    }

    // Deduct physical stock only when enough stock remains.
    public function deduct(int $id, int $quantity): void
    {
        $this->model->deduct($id, $quantity);
    }

    // Save the provider result and the amount and currency that were verified.
    public function observation(int $id, string $status, string $channel, ?string $paidAt, int $amount, string $currency, ?string $reason): void
    {
        $this->model->observation($id, $status, $channel, $paidAt, $amount, $currency, $reason);
    }

    // Record why a payment needs reconciliation or manual review.
    public function reason(int $id, string $reason): void
    {
        $this->model->reason($id, $reason);
    }

    // Mark this payment as the accepted payment for its order.
    public function accept(int $id): void
    {
        $this->model->accept($id);
    }

    // Mark the order paid and record that its inventory was deducted.
    public function paid(int $order, string $paidAt): void
    {
        $this->model->paid($order, $paidAt);
    }

    // Mark the order as needing payment review without overwriting unrelated statuses.
    public function exception(int $order, string $paidAt): void
    {
        $this->model->exception($order, $paidAt);
    }
}
