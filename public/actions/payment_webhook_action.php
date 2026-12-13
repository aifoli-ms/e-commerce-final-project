<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short payment webhook entry script delegating directly to runAction().
 *
 * My contribution:
 * - I wrote this action wrapper following the semester lab
 *   request-routing pattern for Delish by Harness.
 */
declare(strict_types=1);

// Load the shared error handling, session setup, and request-method checks.
require_once dirname(__DIR__, 2) . '/app/action.php';

// Handle a signed payment notification without starting a browser session.
// The final true argument keeps browser sessions out of server-to-server notifications.
runAction(['POST'], static fn(string $method): App\Core\Response => (new App\Actions\PaymentActions())->webhook(), true);
