<?php
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI helped draft createCustomer(), byEmail(), updateProfile(), and replacePassword() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 50% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Read and update customer accounts in the database.
final class UserRepository
{
    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Create a customer account using an already-hashed password.
    public function createCustomer(string $first, string $last, string $email, string $hash, ?string $phone = null): int
    {
        $query = $this->db->prepare(
            "INSERT INTO delish_users(first_name,last_name,email,password_hash,phone,role) VALUES (?,?,?,?,?,'customer')",
        );
        $query->execute([$first, $last, $email, $hash, $phone]);
        return (int) $this->db->lastInsertId();
    }

    // Find the account and password information needed for sign-in.
    public function byEmail(string $email): ?array
    {
        $query = $this->db->prepare('SELECT id,password_hash,session_version FROM delish_users WHERE email=?');
        $query->execute([$email]);
        return $query->fetch() ?: null;
    }

    // Save the customer name and phone number.
    public function updateProfile(int $id, string $first, string $last, ?string $phone): void
    {
        $query = $this->db->prepare('UPDATE delish_users SET first_name=?,last_name=?,phone=? WHERE id=?');
        $query->execute([$first, $last, $phone, $id]);
    }

    // Change the password only if the previous hash still matches, and invalidate older sessions.
    public function replacePassword(int $id, string $previous, string $next): bool
    {
        $query = $this->db->prepare(
            'UPDATE delish_users SET password_hash=?,session_version=session_version+1 WHERE id=? AND BINARY password_hash=?',
        );
        $query->execute([$next, $id, $previous]);
        return $query->rowCount() === 1;
    }

    // Update an older password hash only if it has not changed in the meantime.
    public function rehashPassword(int $id, string $previous, string $next): void
    {
        $query = $this->db->prepare('UPDATE delish_users SET password_hash=? WHERE id=? AND BINARY password_hash=?');
        $query->execute([$next, $id, $previous]);
    }

    // Load account details without returning the password hash.
    public function publicDetails(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT id,first_name,last_name,email,phone,role,session_version FROM delish_users WHERE id=?',
        );
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }
}
