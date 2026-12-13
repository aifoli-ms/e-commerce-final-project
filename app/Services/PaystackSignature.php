<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI helped implement valid() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 65%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

// Verify that a payment notification has a valid provider signature.
final class PaystackSignature
{
    // Check the supported signature formats, including their time limit when applicable.
    public static function valid(string $body, mixed $legacy, mixed $modern, array $settings, ?int $now = null): bool
    {
        if ($settings['webhook_secret'] === '') {
            return is_string($legacy) &&
                preg_match('/^[a-f0-9]{128}$/D', $legacy) &&
                hash_equals(hash_hmac('sha512', $body, $settings['secret_key']), $legacy);
        }
        // Once whsec is configured, never downgrade to the timestamp-free header.
        if (!is_string($modern) || strlen($modern) > 2048) {
            return false;
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $modern) as $part) {
            $part = trim($part);
            if (preg_match('/^t=([0-9]{1,12})$/D', $part, $match)) {
                if ($timestamp !== null) {
                    return false;
                }
                $timestamp = $match[1];
            } elseif (preg_match('/^v1=([a-zA-Z0-9_-]{1,100}):([a-f0-9]{128})$/D', $part, $match)) {
                $signatures[] = $match[2];
            }
        }
        if ($timestamp === null || abs(($now ?? time()) - (int) $timestamp) > 300) {
            return false;
        }
        $expected = hash_hmac('sha512', $timestamp . '.' . $body, $settings['webhook_secret']);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }
        return false;
    }
}
