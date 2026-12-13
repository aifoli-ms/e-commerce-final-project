<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This file is a straightforward associative array mapping environment values to settings.
 *
 * My contribution:
 * - I wrote this configuration file following the semester lab setup
 *   to group app, Paystack, review-key, and database settings for Delish by Harness.
 */
// Collect app settings from environment values or private configuration defaults.

declare(strict_types=1);

use App\Core\Environment as Env;

return [
    'environment' => Env::get('APP_ENV', 'local'),
    'local_review_previews' => Env::get('APP_ENV', 'local') === 'local' && Env::get('LOCAL_REVIEW_PREVIEWS') === '1',
    'url' => Env::get('APP_URL', 'http://localhost:8080'),
    'pickup_details' => Env::get('PICKUP_DETAILS'),
    // Keep provider mode, keys, channels, and stock-hold settings together.
    'paystack' => [
        'mode' => Env::get('PAYSTACK_MODE', 'test'),
        'secret_key' => Env::get('PAYSTACK_SECRET_KEY'),
        'channels' => Env::get('PAYSTACK_CHANNELS'),
        'allow_http_live' => Env::get('PAYSTACK_ALLOW_HTTP_LIVE', '0') === '1',
        'allow_http_test' => Env::get('PAYSTACK_ALLOW_HTTP_TEST', '0') === '1',
        'webhook_secret' => Env::get('PAYSTACK_WEBHOOK_SECRET'),
        'reservation_minutes' => Env::get('STOCK_RESERVATION_MINUTES', '30'),
    ],
    // Use a separate signing key for guest purchase-review codes.
    'review_signing_key' => Env::get('REVIEW_SIGNING_KEY'),
    // Read the database connection values without embedding credentials in application code.
    'database' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => Env::get('DB_PORT', '3306'),
        'name' => Env::get('DB_DATABASE'),
        'username' => Env::get('DB_USERNAME'),
        'password' => Env::get('DB_PASSWORD'),
    ],
];
