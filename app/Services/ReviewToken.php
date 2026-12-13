<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped implement issue(), signature(), claims(), and valid() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 70%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

// Create and check signed codes that let guests review their own purchases.
final class ReviewToken
{
    public const LIFETIME = 7 * 86400;
    // Require a valid signing key before handling guest review codes.
    public function __construct(private string $key)
    {
        if (!preg_match('/^[a-f0-9]{64}$/Di', $key)) {
            throw new \InvalidArgumentException('Guest review signing is not configured.');
        }
    }

    // Create an expiring signed code tied to one order, item, and email address.
    public function issue(int $order, int $item, string $email, ?int $now = null): string
    {
        if ($order < 1 || $item < 1) {
            throw new \InvalidArgumentException('Invalid review scope.');
        }
        $body =
            'rv1.' . $order . '.' . $item . '.' . (($now ?? time()) + self::LIFETIME) . '.' . bin2hex(random_bytes(16));
        return $body . '.' . $this->signature($body, $email);
    }

    // Sign the code contents together with the customer email address.
    private function signature(string $body, string $email): string
    {
        return hash_hmac('sha256', 'review-submit|' . $body . '|' . hash('sha256', $email), hex2bin($this->key));
    }

    // Read the order, item, and expiry from a correctly structured code.
    public static function claims(mixed $token): ?array
    {
        if (
            !is_string($token) ||
            strlen($token) > 256 ||
            !preg_match(
                '/^rv1\.([1-9][0-9]{0,17})\.([1-9][0-9]{0,17})\.([0-9]{10,12})\.([a-f0-9]{32})\.([a-f0-9]{64})$/D',
                $token,
                $match,
            )
        ) {
            return null;
        }
        return ['order' => (int) $match[1], 'item' => (int) $match[2], 'expires' => (int) $match[3]];
    }

    // Check the purchase scope, expiry, and signature of a guest review code.
    public function valid(mixed $token, int $order, int $item, string $email, ?int $now = null): bool
    {
        $claims = self::claims($token);
        $time = $now ?? time();
        if (
            !$claims ||
            $claims['order'] !== $order ||
            $claims['item'] !== $item ||
            $claims['expires'] <= $time ||
            $claims['expires'] > $time + self::LIFETIME
        ) {
            return false;
        }
        $last = strrpos($token, '.');
        return hash_equals($this->signature(substr($token, 0, $last), $email), substr($token, $last + 1));
    }
}
