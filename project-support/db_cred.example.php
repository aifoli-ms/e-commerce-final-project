<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a plain configuration constant template copied for local or hosted setups.
 *
 * My contribution:
 * - I wrote this sample configuration file based on the semester lab
 *   database credential template for Delish by Harness.
 */
// Example private settings file to copy and fill in for a local or hosted installation.

declare(strict_types=1);

// Copy to ../db_cred.php and enter your server configuration.
define('LOCAL_REVIEW_PREVIEWS', '1');
define('PAYSTACK_MODE', 'test');
define('PAYSTACK_SECRET_KEY', '');
define('PAYSTACK_CHANNELS', 'mobile_money,card');
define('DATABASE', 'YOUR_DATABASE');
define('SERVER', 'localhost');
define('USERNAME', 'YOUR_USERNAME');
define('PASSWD', '');
define('APP_ENV', 'local');
define('APP_URL', 'https://YOUR_HOST/YOUR_PUBLIC_PATH');
define('DB_PORT', '3306');

// Enable only for a non-production HTTP test demonstration.
define('PAYSTACK_ALLOW_HTTP_TEST', '0');

// Enables live hosted checkout with an HTTP storefront and callback.
define('PAYSTACK_ALLOW_HTTP_LIVE', '0');
