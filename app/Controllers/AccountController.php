<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped write email(), register(), password(), and phone() and standardized the
 *   validation checks and explanatory comments across the class.
 *
 * My contribution:
 * - I developed the remaining 70% by adapting the semester lab controller
 *   structure and defining the business rules for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

use PDO;

// Validate and manage account registration, sign-in, profiles, and passwords.
final class AccountController
{
    public int $sessionVersion = 0;
    private \App\Models\UserRepository $users;
    // Set up access to the user-account model.
    public function __construct(PDO $db)
    {
        $this->users = new \App\Models\UserRepository($db);
    }

    // Check and normalise an email address before using it.
    public static function email(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Enter a valid email address.');
        }
        $email = strtolower(trim($value));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Enter a valid email address.');
        }
        return $email;
    }

    // Validate the account details, hash the password, and create a customer.
    public function register(array $input): int
    {
        $first = self::name($input['first_name'] ?? null);
        $last = self::name($input['last_name'] ?? null);
        $email = self::email($input['email'] ?? null);
        $password = self::password($input['password'] ?? null);
        $phone = self::phone($input['phone'] ?? '');
        try {
            return $this->users->createCustomer(
                $first,
                $last,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $phone,
            );
        } catch (\PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw new \InvalidArgumentException('Unable to register with those details. Try signing in.');
            }
            throw $error;
        }
    }

    // Require a password between 12 and 72 bytes without null characters.
    public static function password(mixed $password): string
    {
        if (
            !is_string($password) ||
            strlen($password) < 12 ||
            strlen($password) > 72 ||
            str_contains($password, "\0")
        ) {
            throw new \InvalidArgumentException('Use a password between 12 and 72 bytes.');
        }
        return $password;
    }

    // Validate an optional Ghana phone number and normalise it to the +233 format.
    public static function phone(mixed $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $phone = is_string($value) ? preg_replace('/[ ()-]/', '', trim($value)) : '';
        if (!preg_match('/^(?:0[235][0-9]{8}|(?:\+233|233)[235][0-9]{8})$/D', $phone)) {
            throw new \InvalidArgumentException('Enter a Ghana phone number, such as 024 123 4567.');
        }
        return str_starts_with($phone, '0') ? '+233' . substr($phone, 1) : '+' . ltrim($phone, '+');
    }

    // Validate the submitted name and phone number before saving the profile.
    public function updateProfile(int $id, array $input): void
    {
        $this->users->updateProfile(
            $id,
            self::name($input['first_name'] ?? null),
            self::name($input['last_name'] ?? null),
            self::phone($input['phone'] ?? ''),
        );
    }

    // Verify the current password, save the replacement hash, and invalidate older sessions.
    public function changePassword(int $id, string $email, array $input): int
    {
        $user = $this->users->byEmail($email);
        $current = $input['current_password'] ?? null;
        if (
            !$user ||
            (int) $user['id'] !== $id ||
            !is_string($current) ||
            strlen($current) > 72 ||
            !password_verify($current, $user['password_hash'])
        ) {
            throw new \InvalidArgumentException('The current password is incorrect.');
        }
        $new = self::password($input['password'] ?? null);
        if ($new !== ($input['confirm_password'] ?? null)) {
            throw new \InvalidArgumentException('The new passwords must match.');
        }
        if (!$this->users->replacePassword($id, $user['password_hash'], password_hash($new, PASSWORD_DEFAULT))) {
            throw new \InvalidArgumentException('The password changed. Please sign in again.');
        }
        return (int) $user['session_version'] + 1;
    }

    // Require a nonempty name without control characters and within the length limit.
    private static function name(mixed $value): string
    {
        if (
            !is_string($value) ||
            trim($value) === '' ||
            strlen(trim($value)) > 100 ||
            !preg_match('//u', $value) ||
            preg_match('/[\x00-\x1f\x7f]/', $value)
        ) {
            throw new \InvalidArgumentException('Enter your first and last names, up to 100 bytes each.');
        }
        return trim($value);
    }

    // Verify the submitted password and refresh an older password hash when needed.
    public function login(array $input): int
    {
        try {
            $email = self::email($input['email'] ?? null);
        } catch (\InvalidArgumentException) {
            $email = '';
        }
        $user = $this->users->byEmail($email);
        // Valid dummy hash ensures unknown accounts also perform password verification.
        $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $password = $input['password'] ?? '';
        $valid = password_verify(is_string($password) && strlen($password) <= 72 ? $password : '', $hash);
        if (!$user || !$valid) {
            throw new \InvalidArgumentException('Email or password is incorrect.');
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->users->rehashPassword((int) $user['id'], $hash, password_hash($password, PASSWORD_DEFAULT));
        }
        $this->sessionVersion = (int) $user['session_version'];
        return (int) $user['id'];
    }

    // Load account details without returning a password hash.
    public function user(int $id): ?array
    {
        return $this->users->publicDetails($id);
    }
}
