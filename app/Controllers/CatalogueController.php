<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI helped write categories(), products(), page(), and sizes() and standardized the
 *   validation checks and explanatory comments across the class.
 *
 * My contribution:
 * - I developed the remaining 60% by adapting the semester lab controller
 *   structure and defining the business rules for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class CatalogueController
{
    private \App\Models\Catalogue $model;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\Catalogue($db);
    }

    // Load categories that contain active products and prepare their display names.
    public function categories(): array
    {
        return $this->model->categories();
    }

    // Load active products with their starting prices and availability.
    public function products(?int $category = null, string $search = ''): array
    {
        return $this->model->products($category, $search);
    }

    // Load one page of products that match the search, price, size, stock, and sorting options.
    public function page(?int $category, array $filters, int $page, int $perPage): array
    {
        return $this->model->page($category, $filters, $page, $perPage);
    }

    // List the sizes or pack options offered by active products.
    public function sizes(): array
    {
        return $this->model->sizes();
    }

    // Load one active product and its active pack options.
    public function product(int $id): ?array
    {
        return $this->model->product($id);
    }

    // Find the active product that replaced or now contains an older product or variant.
    public function groupedDestination(int $id, ?int $variant = null): ?array
    {
        return $this->model->groupedDestination($id, $variant);
    }

    // Find other active products in the same category.
    public function related(int $product, int $category): array
    {
        return $this->model->related($product, $category);
    }
}
