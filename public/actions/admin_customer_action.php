<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a thin admin customer entry script with basic ID/slug format checks.
 *
 * My contribution:
 * - I wrote this action wrapper following the semester lab
 *   request-routing pattern for Delish by Harness.
 */
declare(strict_types=1);

// Load the shared error handling, session setup, and request-method checks.
require_once dirname(__DIR__, 2) . '/app/action.php';

// Show one customer and their order history using the customer ID.

runAction(['GET'], static function (): App\Core\Response {
    // Read the requested ID or name before checking that it has the expected format.
    $value = $_GET['id'] ?? '';
    // A legacy path parameter takes priority over query values.
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (is_string($path) && preg_match('~/(?:admin/customers/([1-9][0-9]{0,17}))$~D', $path, $matches)) {
        $value = $matches[1];
    }
    // Reject invalid values before passing them to the page handler.
    if (!is_string($value) || !preg_match('~^[1-9][0-9]{0,17}$~D', $value)) {
        return new App\Core\Response('Invalid page request.', 400);
    }
    return (new App\Actions\AdminActions())->customer($value);
});
