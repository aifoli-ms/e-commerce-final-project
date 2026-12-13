<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short not found entry script delegating directly to runAction().
 *
 * My contribution:
 * - I wrote this action wrapper following the semester lab
 *   request-routing pattern for Delish by Harness.
 */
declare(strict_types=1);

// Load the shared error handling, session setup, and request-method checks.
require_once dirname(__DIR__, 2) . '/app/action.php';

// Show a page-not-found response for an address the application does not recognise.

// An unknown address stays a 404 regardless of the request method.
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
runAction([$method === 'HEAD' ? 'GET' : $method], static fn(): App\Core\Response => new App\Core\Response(
    App\Core\View::render('errors/message', [
        'title' => 'Page not found',
        'message' => 'The page you requested is unavailable.',
    ]),
    404,
));
