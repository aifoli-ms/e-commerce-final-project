<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short admin password entry script delegating directly to runAction().
 *
 * My contribution:
 * - I wrote this action wrapper following the semester lab
 *   request-routing pattern for Delish by Harness.
 */
declare(strict_types=1);

// Load the shared error handling, session setup, and request-method checks.
require_once dirname(__DIR__, 2) . '/app/action.php';

// Show the admin password form on GET, or process a password change on POST.
runAction(['GET', 'POST'], static fn(string $method): App\Core\Response => match ($method) {
        'GET' => (new App\Actions\AdminActions())->password(),
        'POST' => (new App\Actions\AdminActions())->changePassword(),
    }, false);
