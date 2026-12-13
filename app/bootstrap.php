<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short startup script checking the PHP version, registering autoloading, and loading config.
 *
 * My contribution:
 * - I wrote this bootstrap file based on the semester lab
 *   application initialization pattern for Delish by Harness.
 */
// Check the PHP runtime, register class loading, and load the application settings.

declare(strict_types=1);

// Require the PHP version supported by the application.
if (PHP_VERSION_ID < 80200) {
    throw new RuntimeException('PHP 8.2 or newer is required.');
}
// Require 64-bit integers for exact price calculations.
if (PHP_INT_SIZE < 8) {
    throw new RuntimeException('A 64-bit PHP runtime is required for exact monetary calculations.');
}
// Load App classes from their matching file paths when they are first used.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) {
            require $path;
        }
    }
});
// Use a consistent timezone for application dates.
date_default_timezone_set('UTC');
// Load private deployment values before resolving the shared settings array.
require_once dirname(__DIR__) . '/db_cred.php';
return require dirname(__DIR__) . '/config/app.php';
