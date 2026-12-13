<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this core utility, helping write start(), secure(), userId(), and csrf()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Manage browser sessions, sign-in state, form tokens, cart cookies, and notices.
final class Session
{
    // Start a protected browser session and check its expiry and account session version.
    public static function start(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('delish_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => self::secure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 1800) {
            $_SESSION = [];
            session_regenerate_id(true);
            self::cartCookie(bin2hex(random_bytes(32)));
        }
        if (self::userId() !== null) {
            $config = require dirname(__DIR__, 2) . '/config/app.php';
            $user = (new \App\Models\UserRepository(Database::connect($config['database'])))->publicDetails(
                self::userId(),
            );
            if (!$user || (int) $user['session_version'] !== (int) ($_SESSION['session_version'] ?? 0)) {
                self::logout();
                self::cartCookie(bin2hex(random_bytes(32)));
            }
        }
        $_SESSION['last_seen'] = time();
    }

    // Check whether cookies should only be sent over HTTPS.
    public static function secure(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            str_starts_with(Environment::get('APP_URL'), 'https://');
    }

    // Return the signed-in account ID, or null for a guest.
    public static function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    // Create or reuse the random token used to protect this session's forms.
    public static function csrf(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    // Compare the submitted form token with the token stored in the session.
    public static function validCsrf(mixed $token): bool
    {
        return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }

    // Start a fresh signed-in session and keep access to previously saved guest orders.
    public static function login(int $id, int $version = 0): void
    {
        session_regenerate_id(true);
        $orders = $_SESSION['order_access'] ?? [];
        $_SESSION = [
            'user_id' => $id,
            'session_version' => $version,
            'last_seen' => time(),
            'csrf' => bin2hex(random_bytes(32)),
            'order_access' => $orders,
        ];
    }

    // Clear the session data and replace the session ID.
    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    // Read a valid cart cookie or create a fresh random token.
    public static function cartToken(): string
    {
        $token = $_COOKIE['delish_cart'] ?? '';
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? $token : bin2hex(random_bytes(32));
    }

    // Save the cart token in a protected cookie and make it available during this request.
    public static function cartCookie(string $token): void
    {
        setcookie('delish_cart', $token, [
            'expires' => time() + 30 * 86400,
            'path' => '/',
            'secure' => self::secure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['delish_cart'] = $token;
    }

    // Save a message to display on the next page.
    public static function flash(string $message): void
    {
        $_SESSION['notice'] = $message;
    }

    // Read the saved message once and remove it from the session.
    public static function notice(): ?string
    {
        $message = $_SESSION['notice'] ?? null;
        unset($_SESSION['notice']);
        return $message;
    }
}
