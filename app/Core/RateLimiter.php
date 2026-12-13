<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of this core utility, helping write allow()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 60%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Count attempts in the database so limits apply across browser sessions.
final class RateLimiter
{
    // Cross-session counters contain hashes only; the database serializes each bucket.
    public static function allow(string $scope, string $identity, int $maximum = 10, int $window = 900): bool
    {
        if ($maximum < 1 || $window < 1 || $window > 86400) {
            throw new \InvalidArgumentException('Invalid rate-limit configuration.');
        }
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        // Own connection/transaction: never commit a caller's business transaction.
        $db = Database::connect($config['database']);
        $bucket = hash('sha256', $scope . "\0" . $identity);
        $db->beginTransaction();
        try {
            // The upsert acquires the bucket lock even on its first concurrent use.
            $db->prepare(
                'INSERT INTO delish_rate_limits (bucket_hash,attempt_count,expires_at)
                VALUES (?,0,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND))
                ON DUPLICATE KEY UPDATE bucket_hash=bucket_hash',
            )->execute([$bucket, $window]);
            $query = $db->prepare('SELECT attempt_count,expires_at<=UTC_TIMESTAMP() AS expired
                FROM delish_rate_limits WHERE bucket_hash=? FOR UPDATE');
            $query->execute([$bucket]);
            $state = $query->fetch();
            $count = (int) $state['attempt_count'];
            if ($state['expired']) {
                $count = 0;
                $db->prepare(
                    'UPDATE delish_rate_limits SET attempt_count=0,
                    expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND) WHERE bucket_hash=?',
                )->execute([$window, $bucket]);
            }
            $allowed = $count < $maximum;
            if ($allowed) {
                $db->prepare(
                    'UPDATE delish_rate_limits SET attempt_count=attempt_count+1 WHERE bucket_hash=?',
                )->execute([$bucket]);
            }
            $db->commit();
            return $allowed;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // Fail closed: database errors never disable throttling.
            throw $error;
        }
    }
}
