<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this core utility, helping write report(), supportCode(), and response()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 70%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Record safe diagnostics and build error pages without exposing private details.
final class ErrorHandler
{
    // Log the exception type and source location without including sensitive payloads.
    public static function report(\Throwable $error): void
    {
        // No exception messages, request URLs, credentials or provider payloads in logs.
        $entry =
            gmdate('c') .
            ' unhandled_exception class=' .
            get_class($error) .
            ' file=' .
            basename($error->getFile()) .
            ' line=' .
            $error->getLine() .
            PHP_EOL;
        // Use PHP's configured server log so no project log directory is needed.
        error_log('Delish: ' . rtrim($entry));
    }

    /** A fixed support code; never expose raw database messages or credentials. */
    // Choose a fixed support code for common configuration and account failures.
    public static function supportCode(\Throwable $error): string
    {
        if ($error instanceof \PDOException) {
            return match ((int) ($error->errorInfo[1] ?? 0)) {
                1045 => 'DB_LOGIN_REJECTED',
                1044, 1142 => 'DB_PERMISSION_DENIED',
                1049 => 'DB_NOT_FOUND',
                1146 => 'DB_TABLE_MISSING',
                1054 => 'DB_COLUMN_MISSING',
                2002, 2003 => 'DB_CONNECTION_FAILED',
                default => 'DB_ERROR',
            };
        }
        if ($error instanceof \RuntimeException && $error->getMessage() === 'MySQL 8.0.16 or newer is required.') {
            return 'DB_VERSION_UNSUPPORTED';
        }
        return match (basename($error->getFile())) {
            'RateLimiter.php' => 'RATE_LIMIT_ERROR',
            'Session.php' => 'SESSION_ERROR',
            'AccountController.php' => 'AUTHENTICATION_ERROR',
            'CartController.php' => 'CART_MERGE_ERROR',
            'AccountActions.php' => 'ACCOUNT_FLOW_ERROR',
            default => 'APPLICATION_ERROR',
        };
    }

    // Record an unexpected failure and return a safe error page.
    public static function response(\Throwable $error): Response
    {
        self::report($error);
        return new Response(
            View::render('errors/message', [
                'title' => 'Something went wrong',
                'message' => 'Please try again later.',
            ]),
            500,
            [
                'X-Delish-Error' => self::supportCode($error),
                // Basename/line only, matching our sanitized private log; no server path.
                'X-Delish-Source' =>
                    preg_replace('/[^a-zA-Z0-9_.-]/', '', basename($error->getFile())) . ':' . $error->getLine(),
            ],
        );
    }
}
