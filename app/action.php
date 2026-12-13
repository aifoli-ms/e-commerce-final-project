<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this bootstrap wrapper, helping structure runAction()
 *   with HTTP method checks, session startup options, and shared error handling.
 *
 * My contribution:
 * - I wrote the remaining 70% based on the semester lab request setup
 *   to keep action scripts concise across Delish by Harness.
 */
declare(strict_types=1);

// Shared setup only. Each action script chooses its own handler and allowed methods.
function runAction(array $methods, callable $operation, bool $webhook = false): void
{
    // Keep raw errors out of the page and let the shared error handler produce the response.
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    error_reporting(E_ALL);
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    try {
        $config = require __DIR__ . '/bootstrap.php';
        // Apply the existing HTTPS rule before handling any live-payment requests.
        $liveHttpAllowed = $config['paystack']['allow_http_live'] && parse_url($config['url'], PHP_URL_SCHEME) === 'http';
        if (
            $config['paystack']['mode'] === 'live' && !$liveHttpAllowed &&
            !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
        ) {
            (new App\Core\Response('Open the secure HTTPS storefront to continue.', 403, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]))->send($method === 'HEAD');
            return;
        }
        // Keep links and redirects correct when the app is hosted inside a subfolder.
        App\Core\AppUrl::configure($_SERVER['SCRIPT_NAME'] ?? '/index.php', $_SERVER['REDIRECT_DELISH_BASE'] ?? ($_SERVER['DELISH_BASE'] ?? ($_SERVER['CONTEXT_PREFIX'] ?? '')));
        // Start a browser session for page requests, but not for payment-provider notifications.
        if (!$webhook) {
            App\Core\Session::start();
        }
        // Use the GET handler for HEAD requests, then omit the response body when sending.
        $lookup = $method === 'HEAD' ? 'GET' : $method;
        // Reject methods that this action script has not allowed.
        if (!in_array($lookup, $methods, true)) {
            $allowed = [];
            foreach ($methods as $allowedMethod) {
                $allowed[] = $allowedMethod;
                if ($allowedMethod === 'GET') {
                    $allowed[] = 'HEAD';
                }
            }
            $response = new App\Core\Response(
                App\Core\View::render('errors/message', [
                    'title' => 'Method not allowed',
                    'message' => 'This request method is unavailable.',
                ]),
                405,
                ['Allow' => implode(', ', $allowed)],
            );
        } else {
            // Run the handler selected by this action script after shared checks have passed.
            $response = $operation($lookup);
        }
    // Turn unexpected failures into a safe error response instead of exposing internal details.
    } catch (Throwable $error) {
        if (class_exists(App\Core\ErrorHandler::class)) {
            $response = App\Core\ErrorHandler::response($error);
        } else {
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
            header('Cache-Control: no-store');
            echo 'The application is temporarily unavailable.';
            return;
        }
    }
    $response->send($method === 'HEAD');
}
