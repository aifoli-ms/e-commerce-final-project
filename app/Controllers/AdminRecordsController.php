<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped write actor(), row(), listing(), and categories() and standardized the
 *   validation checks and explanatory comments across the class.
 *
 * My contribution:
 * - I developed the remaining 70% by adapting the semester lab controller
 *   structure and defining the business rules for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class AdminRecordsController
{
    private \App\Models\AdminRepository $model;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\AdminRepository($db);
    }

    // Load the account performing an admin action, optionally locking its record.
    public function actor(int $id, bool $lock = false): ?array
    {
        return $this->model->actor($id, $lock);
    }

    // Load one record from an allowed management section.
    public function row(string $kind, int $id, bool $lock = false): ?array
    {
        return $this->model->row($kind, $id, $lock);
    }

    // Load a page of management records using the selected filters.
    public function listing(string $kind, int $page, array $options = array (
)): array
    {
        return $this->model->listing($kind, $page, $options);
    }

    // List category IDs and names for admin forms.
    public function categories(): array
    {
        return $this->model->categories();
    }

    // List product IDs and names for admin forms.
    public function products(): array
    {
        return $this->model->products();
    }

    // List the numbered delivery zones.
    public function numberedZones(): array
    {
        return $this->model->numberedZones();
    }

    // Insert a new management record or update an existing one.
    public function save(string $kind, ?int $id, array $data): int
    {
        return $this->model->save($kind, $id, $data);
    }

    // Check whether any product still belongs to a category.
    public function categoryUsed(int $id): bool
    {
        return $this->model->categoryUsed($id);
    }

    // Delete the category record after the controller has checked that deletion is allowed.
    public function deleteCategory(int $id): void
    {
        $this->model->deleteCategory($id);
    }

    // Record who performed an admin action and the details of the change.
    public function audit(int $actor, string $action, string $entity, int $id, array $details): void
    {
        $this->model->audit($actor, $action, $entity, $id, $details);
    }

    // Count the records used in the admin dashboard totals.
    public function dashboard(): array
    {
        return $this->model->dashboard();
    }

    // Load matching orders and the information needed to move between pages.
    public function orders(?string $status, string $search, int $page): array
    {
        return $this->model->orders($status, $search, $page);
    }

    // Load one order, optionally locking it before changes.
    public function order(int $id, bool $lock = false): ?array
    {
        return $this->model->order($id, $lock);
    }

    // Load the products and quantities recorded on an order.
    public function orderItems(int $id): array
    {
        return $this->model->orderItems($id);
    }

    // Load payment attempts for an order, optionally locking their records.
    public function payments(int $id, bool $lock = false): array
    {
        return $this->model->payments($id, $lock);
    }

    // Load the recorded admin status changes for an order.
    public function history(int $id): array
    {
        return $this->model->history($id);
    }

    // Save the order status selected by the controller.
    public function transition(int $id, string $status): void
    {
        $this->model->transition($id, $status);
    }

    // Load reviews with the selected moderation status and count matching reviews.
    public function reviews(string $status, int $page): array
    {
        return $this->model->reviews($status, $page);
    }

    // Load one review, optionally locking it before moderation.
    public function review(int $id, bool $lock = false): ?array
    {
        return $this->model->review($id, $lock);
    }

    // Find the order belonging to a purchased item.
    public function reviewOrder(int $item): int
    {
        return $this->model->reviewOrder($item);
    }

    // Save the moderation status selected by the controller.
    public function moderate(int $id, string $status): void
    {
        $this->model->moderate($id, $status);
    }

    // Take a database lock so two requests cannot provision an administrator at the same time.
    public function provisionLock(): bool
    {
        return $this->model->provisionLock();
    }

    // Release the administrator-provisioning lock.
    public function releaseProvisionLock(): void
    {
        $this->model->releaseProvisionLock();
    }

    // Check whether an administrator account already exists.
    public function hasAdmin(): bool
    {
        return $this->model->hasAdmin();
    }

    // Insert a new administrator account using an already-hashed password.
    public function createAdmin(string $first, string $last, string $email, string $hash): int
    {
        return $this->model->createAdmin($first, $last, $email, $hash);
    }
}
