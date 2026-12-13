<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI helped write zones(), zone(), locations(), and byKey() and standardized the
 *   validation checks and explanatory comments across the class.
 *
 * My contribution:
 * - I developed the remaining 65% by adapting the semester lab controller
 *   structure and defining the business rules for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class OrderController
{
    private \App\Models\OrderRepository $model;

    public const CUSTOMER_FILTERS = \App\Models\OrderRepository::CUSTOMER_FILTERS;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\OrderRepository($db);
    }

    // List active delivery zones that have usable delivery options.
    public function zones(?int $id = null): array
    {
        return $this->model->zones($id);
    }

    // Find one available delivery zone.
    public function zone(int $id): ?array
    {
        return $this->model->zone($id);
    }

    // Load active delivery locations and their effective delivery fees.
    public function locations(?int $id = null, bool $overridesOnly = false): array
    {
        return $this->model->locations($id, $overridesOnly);
    }

    // Find an order already created for a checkout key.
    public function byKey(string $hash): ?array
    {
        return $this->model->byKey($hash);
    }

    // Find an order using its customer-facing reference.
    public function byReference(string $reference): ?array
    {
        return $this->model->byReference($reference);
    }

    // Load an order's item snapshots and any related review information.
    public function items(int $order): array
    {
        return $this->model->items($order);
    }

    // Load recorded status changes for the customer order page.
    public function transitionsFor(int $order): array
    {
        return $this->model->transitionsFor($order);
    }

    // Insert a new order using the server-prepared values.
    public function create(array $values): int
    {
        return $this->model->create($values);
    }

    // Save the product details, quantity, and price recorded at checkout.
    public function addItem(int $order, array $item): void
    {
        $this->model->addItem($order, $item);
    }

    // Link an ordered quantity to the cart quantity lot it came from.
    public function allocate(int $order, array $lot): void
    {
        $this->model->allocate($order, $lot);
    }

    // Load recent orders belonging to one customer.
    public function forUser(int $user): array
    {
        return $this->model->forUser($user);
    }

    // Load a page of the customer's orders with the requested status filter.
    public function customerOrders(int $user, string $status, int $page): array
    {
        return $this->model->customerOrders($user, $status, $page);
    }
}
