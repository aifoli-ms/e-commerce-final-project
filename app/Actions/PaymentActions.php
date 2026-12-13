<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the file, helping structure db(), settings(), controller(), and error() and adding
 *   input checks, error responses, and plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 70% based on the semester lab action handlers
 *   and adapted the page flows and form handling for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{Database, ErrorHandler, RateLimiter, Response, Session, View};
use App\Controllers\PaymentRecordsController;
use App\Controllers\OrderController;
use App\Services\{PaymentSettings, PaystackClient, PaystackSignature, ProviderException};
use App\Controllers\PaymentController;
use App\Controllers\CheckoutController;

// Handle payment requests, return visits, and signed provider notifications.
final class PaymentActions
{
    // Injection is PHP-only for automated tests; production has no mock URL or mode switch.
    public function __construct(private ?\Closure $factory = null) {}
    // Connect to the database using the app settings.
    private function db(): \PDO
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return Database::connect($config['database']);
    }

    // Load and validate the payment provider settings.
    private function settings(): array
    {
        return PaymentSettings::load(require dirname(__DIR__, 2) . '/config/app.php');
    }

    // Create the payment controller, or use the factory supplied by a PHP test.
    private function controller(\PDO $db, array $settings): PaymentController
    {
        return $this->factory === null
            ? new PaymentController($db, new PaystackClient($settings['secret_key'], mode: $settings['mode']), $settings)
            : ($this->factory)($db, $settings);
    }

    // Show a payment error with the given response status.
    private function error(string $message, int $status): Response
    {
        return new Response(
            View::render('errors/message', [
                'title' => 'Payment needs your attention',
                'message' => $message,
            ]),
            $status,
        );
    }

    // Find the submitted order and check that this visitor has access to it.
    private function order(\PDO $db): ?array
    {
        $reference = $_POST['order_reference'] ?? null;
        if (!is_string($reference) || !preg_match('/^DH-[A-F0-9]{24}$/D', $reference)) {
            return null;
        }
        $order = (new OrderController($db))->byReference($reference);
        return $order &&
            CheckoutController::canAccess($order, Session::userId(), $_SESSION['order_access'][$reference] ?? null)
            ? $order
            : null;
    }

    // Send the visitor back to the order page.
    private function redirect(string $reference): Response
    {
        return new Response('', 303, ['Location' => '/order?reference=' . rawurlencode($reference)]);
    }

    // Check the form and order access before starting or verifying a payment.
    private function mutation(bool $verify): Response
    {
        // Reject payment form submissions that do not have this session's form token.
        if (!Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->error('Your form expired. Reload the order and try again.', 403);
        }
        $db = $this->db();
        $order = $this->order($db);
        if (!$order) {
            return $this->error('Order unavailable.', 404);
        }
        if (
            !RateLimiter::allow('payment-session', session_id(), 20, 900) ||
            !RateLimiter::allow('payment-ip', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 40, 900)
        ) {
            return $this->error('Too many payment checks. Please try again later.', 429);
        }
        try {
            $service = $this->controller($db, $this->settings());
            // For a status check, verify the latest attempt instead of creating a new one.
            if ($verify) {
                $history = (new PaymentRecordsController($db))->forOrder((int) $order['id']);
                if ($history) {
                    $latest = end($history);
                    $service->verify($latest['transaction_reference']);
                }
                return $this->redirect($order['order_reference']);
            }
            if (isset($_POST['retry']) && $_POST['retry'] !== '1') {
                return $this->error('Invalid retry selection.', 422);
            }
            // Let the controller prepare the payment and return the hosted checkout address.
            $url = $service->start(
                (int) $order['id'],
                Session::userId(),
                $_SESSION['order_access'][$order['order_reference']] ?? null,
                ($_POST['retry'] ?? null) === '1',
            );
            return new Response('', 303, ['Location' => $url]);
        } catch (ProviderException $error) {
            ErrorHandler::report($error);
            return $this->error(
                'Payment could not be confirmed or opened. Your original reference is preserved. Return to the order and check payment status before trying again.',
                503,
            );
        } catch (\InvalidArgumentException $error) {
            return $this->error($error->getMessage(), 422);
        } catch (\DomainException) {
            return $this->error('Order unavailable.', 404);
        }
    }

    // Process a request to open a payment attempt.
    public function start(): Response
    {
        return $this->mutation(false);
    }

    // Process a request to check the latest payment status.
    public function check(): Response
    {
        return $this->mutation(true);
    }

    // Verify the payment reference returned by the provider before showing its result.
    public function callback(): Response
    {
        $reference = $_GET['reference'] ?? null;
        if (!PaymentController::validReference($reference)) {
            return $this->error('Invalid payment reference.', 400);
        }
        $db = $this->db();
        $payment = (new PaymentRecordsController($db))->byReference($reference);
        if (!$payment) {
            return $this->error('Payment reference unavailable.', 404);
        }
        if (!RateLimiter::allow('payment-callback', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 40, 900)) {
            return $this->error('Please check your order again later.', 429);
        }
        try {
            // Verify with the provider; a browser return by itself does not prove payment succeeded.
            $this->controller($db, $this->settings())->verify($reference);
            $order = (new PaymentRecordsController($db))->order((int) $payment['order_id']);
            if (
                $order &&
                CheckoutController::canAccess(
                    $order,
                    Session::userId(),
                    $_SESSION['order_access'][$order['order_reference']] ?? null,
                )
            ) {
                return $this->redirect($order['order_reference']);
            }
            return $this->error(
                'Return using your original guest session or purchasing account to see the order status.',
                200,
            );
        } catch (ProviderException $error) {
            ErrorHandler::report($error);
            return $this->error(
                'Payment verification is temporarily unavailable. Check your order again shortly.',
                503,
            );
        } catch (\InvalidArgumentException) {
            return $this->error('Payment verification is unavailable.', 503);
        }
    }

    // Return a short text response for the payment provider.
    private function plain(string $body, int $status): Response
    {
        return new Response($body, $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    // Check a provider notification and verify successful payments with the controller.
    public function webhook(): Response
    {
        try {
            $settings = $this->settings();
        } catch (\InvalidArgumentException) {
            return $this->plain('Unavailable', 503);
        }
        $stream = fopen('php://input', 'rb');
        // Read at most one byte over the 1 MB limit so oversized notifications can be rejected.
        $raw = stream_get_contents($stream, 1048577);
        fclose($stream);
        if (!is_string($raw) || strlen($raw) > 1048576) {
            return $this->plain('Too large', 413);
        }
        // Check the signature before trusting any data in the notification.
        if (
            !PaystackSignature::valid(
                $raw,
                $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? null,
                $_SERVER['HTTP_PAYSTACK_SIGNATURE'] ?? null,
                $settings,
            )
        ) {
            return $this->plain('Invalid signature', 401);
        }
        try {
            $event = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->plain('Invalid event', 400);
        }
        if (!is_array($event) || !is_string($event['event'] ?? null)) {
            return $this->plain('Invalid event', 400);
        }
        // Acknowledge other event types without trying to mark an order as paid.
        if ($event['event'] !== 'charge.success') {
            return $this->plain('OK', 200);
        }
        if (!is_array($event['data'] ?? null)) {
            return $this->plain('Invalid event', 400);
        }
        $reference = $event['data']['reference'] ?? null;
        if (!PaymentController::validReference($reference)) {
            return $this->plain('Invalid reference', 400);
        }
        $db = $this->db();
        // Ignore a correctly signed event if its payment reference is not known locally.
        if (!(new PaymentRecordsController($db))->byReference($reference)) {
            return $this->plain('OK', 200);
        }
        try {
            // Ask the provider for the payment result instead of relying on the event payload alone.
            $this->controller($db, $settings)->verify($reference);
            return $this->plain('OK', 200);
        } catch (ProviderException $error) {
            ErrorHandler::report($error);
            return $this->plain('Retry later', 503);
        } catch (\Throwable $error) {
            ErrorHandler::report($error);
            return $this->plain('Retry later', 503);
        }
    }
}
