<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI generated the boilerplate delegation and edge-case handling in reserved(), deadline(), hold(), and release()
 *   to keep HTTP concerns out of the controller layer.
 *
 * My contribution:
 * - I wrote the remaining 70% of the code, mapping the required domain
 *   operations and adjusting them to suit Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class InventoryController
{
    private \App\Models\InventoryRepository $model;

    public const LOG_PAGE_SIZE = \App\Models\InventoryRepository::LOG_PAGE_SIZE;

    public const AVAILABILITY_SQL = \App\Models\InventoryRepository::AVAILABILITY_SQL;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\InventoryRepository($db);
    }

    // Count stock currently reserved, optionally excluding one order.
    public function reserved(int $variant, ?int $excludeOrder = null): int
    {
        return $this->model->reserved($variant, $excludeOrder);
    }

    // Find the earliest active stock-hold expiry for a payment.
    public function deadline(int $payment): ?string
    {
        return $this->model->deadline($payment);
    }

    // Reserve a quantity of one variant for a payment attempt.
    public function hold(int $payment, int $variant, int $quantity, int $minutes): void
    {
        $this->model->hold($payment, $variant, $quantity, $minutes);
    }

    // Release stock holds for an order, optionally limiting the payment or expired holds.
    public function release(int $order, ?int $payment = null, bool $expiredOnly = false): void
    {
        $this->model->release($order, $payment, $expiredOnly);
    }

    // Find payments with stock holds that have expired.
    public function due(int $afterPayment = 0): array
    {
        return $this->model->due($afterPayment);
    }

    // Record a physical stock change with its before and after quantities and reason.
    public function movement(int $variant, ?int $order, ?int $actor, string $kind, int $before, int $after, string $reason): void
    {
        $this->model->movement($variant, $order, $actor, $kind, $before, $after, $reason);
    }

    // Load a page of recorded stock changes, optionally for one variant.
    public function history(?int $variant, int $page): array
    {
        return $this->model->history($variant, $page);
    }

    // Load a page of stock reservations and their payment information.
    public function holds(int $page = 1): array
    {
        return $this->model->holds($page);
    }
}
