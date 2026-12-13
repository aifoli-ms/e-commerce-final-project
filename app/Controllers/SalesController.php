<?php
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI assisted with 50% of this controller, focusing on report(), payments(), customers(), and customer()
 *   and consistent inline documentation.
 *
 * My contribution:
 * - I handled the other 50%, building on the semester lab patterns and
 *   tailoring data flow and validation for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class SalesController
{
    private \App\Models\AdminOperations $model;

    public const CUSTOMER_PAGE_SIZE = \App\Models\AdminOperations::CUSTOMER_PAGE_SIZE;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\AdminOperations($db);
    }

    // Calculate sales totals and load transactions for the selected date range.
    public function report(string $from, string $until, ?int $transactionPage = null): array
    {
        return $this->model->report($from, $until, $transactionPage);
    }

    // Find payment records matching the admin search text.
    public function payments(string $search, int $page): array
    {
        return $this->model->payments($search, $page);
    }

    // Find customer accounts matching the admin search text.
    public function customers(string $search, int $page): array
    {
        return $this->model->customers($search, $page);
    }

    // Load one customer account for the admin detail page.
    public function customer(int $id): ?array
    {
        return $this->model->customer($id);
    }
}
