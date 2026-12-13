<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this controller, focusing on createCustomer(), byEmail(), updateProfile(), and replacePassword()
 *   and consistent inline documentation.
 *
 * My contribution:
 * - I handled the other 70%, building on the semester lab patterns and
 *   tailoring data flow and validation for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class CustomerController
{
    private \App\Models\UserRepository $model;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\UserRepository($db);
    }

    // Create a customer account using an already-hashed password.
    public function createCustomer(string $first, string $last, string $email, string $hash, ?string $phone = null): int
    {
        return $this->model->createCustomer($first, $last, $email, $hash, $phone);
    }

    // Find the account and password information needed for sign-in.
    public function byEmail(string $email): ?array
    {
        return $this->model->byEmail($email);
    }

    // Save the customer name and phone number.
    public function updateProfile(int $id, string $first, string $last, ?string $phone): void
    {
        $this->model->updateProfile($id, $first, $last, $phone);
    }

    // Change the password only if the previous hash still matches, and invalidate older sessions.
    public function replacePassword(int $id, string $previous, string $next): bool
    {
        return $this->model->replacePassword($id, $previous, $next);
    }

    // Update an older password hash only if it has not changed in the meantime.
    public function rehashPassword(int $id, string $previous, string $next): void
    {
        $this->model->rehashPassword($id, $previous, $next);
    }

    // Load account details without returning the password hash.
    public function publicDetails(int $id): ?array
    {
        return $this->model->publicDetails($id);
    }
}
