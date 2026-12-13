<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this controller, focusing on localApproved(), item(), existing(), and insert()
 *   and consistent inline documentation.
 *
 * My contribution:
 * - I handled the other 70%, building on the semester lab patterns and
 *   tailoring data flow and validation for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class ReviewRecordsController
{
    private \App\Models\ReviewRepository $model;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\ReviewRepository($db);
    }

    // Load optional sample reviews for local previews.
    public function localApproved(int $product): array
    {
        return $this->model->localApproved($product);
    }

    // Find the purchased item and its current product ID.
    public function item(int $id): ?array
    {
        return $this->model->item($id);
    }

    // Find a review already submitted for this purchased item.
    public function existing(int $item): ?array
    {
        return $this->model->existing($item);
    }

    // Save a new review with a pending moderation status.
    public function insert(int $item, int $rating, ?string $comment): void
    {
        $this->model->insert($item, $rating, $comment);
    }

    // Load approved reviews that still belong to eligible verified purchases.
    public function approved(?int $product = null, int $page = 1, int $pageSize = 20): array
    {
        return $this->model->approved($product, $page, $pageSize);
    }

    // Count eligible approved reviews for each star rating.
    public function distribution(int $product): array
    {
        return $this->model->distribution($product);
    }

    // Calculate review counts and average ratings for a group of products.
    public function ratings(array $products): array
    {
        return $this->model->ratings($products);
    }
}
