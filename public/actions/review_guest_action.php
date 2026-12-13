<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short review guest entry script delegating directly to runAction().
 *
 * My contribution:
 * - I wrote this action wrapper following the semester lab
 *   request-routing pattern for Delish by Harness.
 */
declare(strict_types=1);

// Load the shared error handling, session setup, and request-method checks.
require_once dirname(__DIR__, 2) . '/app/action.php';

// Show the form where a guest can enter a purchase verification code.
runAction(['GET'], static fn(string $method): App\Core\Response => (new App\Actions\ReviewActions())->guest(), false);
