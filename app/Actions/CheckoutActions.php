<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the file, helping structure db(), controller(), error(), and csrf() and adding
 *   input checks, error responses, and plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 70% based on the semester lab action handlers
 *   and adapted the page flows and form handling for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{Database, ErrorHandler, RateLimiter, Response, Session, View};
use App\Controllers\CustomerController;
use App\Controllers\OrderController;
use App\Services\{CheckoutInput, PaymentSettings, PaystackClient};
use App\Controllers\CheckoutController;

// Handle checkout forms, order review, order creation, and order access.
final class CheckoutActions
{
    // Connect to the database using the app settings.
    private function db(): \PDO
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return Database::connect($config['database']);
    }

    // Create the checkout controller with the current pickup information.
    private function controller(): CheckoutController
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return new CheckoutController($this->db(), \App\Controllers\ContentController::pickup($config));
    }

    // Show a checkout error with a link back to the cart.
    private function error(string $message, int $status = 422): Response
    {
        return new Response(
            View::render('errors/message', [
                'title' => 'Checkout needs your attention',
                'message' => $message,
                'retryPath' => '/cart',
                'retryLabel' => 'Return to cart',
            ]),
            $status,
        );
    }

    // Check that the submitted form token matches this browser session.
    private function csrf(): bool
    {
        return Session::validCsrf($_POST['csrf'] ?? null);
    }

    // Prepare a checkout quote and show the customer details form.
    public function form(): Response
    {
        try {
            // Calculate the checkout quote from the current cart and save it for later checks.
            $quote = $this->controller()->quote(Session::cartToken(), Session::userId());
            $_SESSION['checkout_quotes'][$quote['key']] = $quote;
            // Keep the last five quotes so customers can use more than one checkout tab.
            while (count($_SESSION['checkout_quotes']) > 5) {
                array_shift($_SESSION['checkout_quotes']);
            }
            $input = [];
            // Restore saved details when editing a quote, or prefill details from the signed-in account.
            $edit = $_GET['edit'] ?? null;
            if (
                is_string($edit) &&
                preg_match('/^[a-f0-9]{64}$/D', $edit) &&
                ($_SESSION['checkout_quotes'][$edit]['user'] ?? null) === Session::userId()
            ) {
                $input = $_SESSION['checkout_drafts'][$edit]['input'] ?? [];
            } elseif (Session::userId() !== null) {
                $db = $this->db();
                $customer = (new CustomerController($db))->publicDetails(Session::userId());
                $input = array_intersect_key(
                    $customer ?? [],
                    array_flip(['first_name', 'last_name', 'email', 'phone']),
                );
            }
            return $this->renderForm($quote, $input);
        } catch (\InvalidArgumentException $error) {
            return $this->error($error->getMessage());
        } catch (\PDOException $error) {
            return $this->databaseError($error);
        }
    }

    // Return configured payment options, or an empty list if payment setup is incomplete.
    private function paymentChannels(): array
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return PaymentSettings::ready($config) ? PaymentSettings::load($config)['channels'] : [];
    }

    // Show checkout with the entered details and any validation errors.
    private function renderForm(array $quote, array $input = [], array $errors = [], int $status = 200): Response
    {
        if (!isset($input['first_name']) && isset($input['name']) && is_string($input['name'])) {
            $names = preg_split('/\s+/', trim($input['name']), 2);
            $input['first_name'] = $names[0] ?? '';
            $input['last_name'] = $names[1] ?? '';
        }
        return new Response(
            View::render('storefront/checkout', [
                'title' => 'Checkout | Delish by Harness',
                'quote' => $quote,
                'values' => CheckoutInput::values($input),
                'errors' => $errors,
                'checkoutPage' => true,
                'checkoutStep' => 1,
                'paymentChannels' => $this->paymentChannels(),
            ]),
            $status,
        );
    }

    // Record a database failure and show a temporary checkout error.
    private function databaseError(\PDOException $error): Response
    {
        ErrorHandler::report($error);
        return $this->error(
            'Checkout is temporarily unavailable. Return to your cart and check it before trying again.',
            503,
        );
    }

    // Find the saved checkout quote using the key submitted with the form.
    private function quote(): ?array
    {
        $key = $_POST['checkout_key'] ?? null;
        return is_string($key) ? $_SESSION['checkout_quotes'][$key] ?? null : null;
    }

    // Validate the customer details and show the order before it is placed.
    public function review(): Response
    {
        if (!$this->csrf()) {
            return $this->error('Your form expired. Reload checkout and try again.', 403);
        }
        $quote = $this->quote();
        if (!$quote) {
            return $this->error('Checkout expired. Return to your cart and start again.');
        }
        // If this quote already produced an order, return to that order instead of starting again.
        if (isset($_SESSION['checkout_drafts'][$quote['key']]['reference'])) {
            return new Response('', 303, [
                'Location' =>
                    '/order?reference=' . rawurlencode($_SESSION['checkout_drafts'][$quote['key']]['reference']),
            ]);
        }
        // Only keep fields that the checkout form is allowed to submit.
        $input = array_intersect_key($_POST, array_flip(CheckoutInput::FIELDS));
        $validation = CheckoutInput::validate($input);
        if ($validation['errors']) {
            return $this->renderForm($quote, $input, $validation['errors'], 422);
        }
        try {
            $review = $this->controller()->review(Session::cartToken(), Session::userId(), $input, $quote);
            // Save the details the customer entered. The server works out the total and who owns the order.
            $_SESSION['checkout_drafts'][$quote['key']] = [
                'input' => $input,
                // Keep a random access token so a guest can return to their own order.
                'access' => $_SESSION['checkout_drafts'][$quote['key']]['access'] ?? bin2hex(random_bytes(32)),
            ];
            while (count($_SESSION['checkout_drafts']) > 5) {
                array_shift($_SESSION['checkout_drafts']);
            }
            return new Response(
                View::render('storefront/checkout-review', [
                    'title' => 'Review your order',
                    'review' => $review,
                    'key' => $quote['key'],
                    'checkoutPage' => true,
                    'checkoutStep' => 2,
                    'paymentChannels' => $this->paymentChannels(),
                ]),
            );
        } catch (\InvalidArgumentException $error) {
            return $this->renderForm($quote, $input, ['_form' => $error->getMessage()], 422);
        } catch (\PDOException $error) {
            return $this->databaseError($error);
        }
    }

    // Place the order using the quote and details already saved in the session.
    public function create(): Response
    {
        if (!$this->csrf()) {
            return $this->error('Your form expired. Reload checkout and try again.', 403);
        }
        $quote = $this->quote();
        // Require both the saved quote and reviewed details before creating an order.
        $draft = $quote ? $_SESSION['checkout_drafts'][$quote['key']] ?? null : null;
        if (!$quote || !$draft) {
            return $this->error('Review your order before submitting it.');
        }
        if (
            !RateLimiter::allow('checkout', session_id(), 20, 900) ||
            !RateLimiter::allow('checkout-ip', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 30, 900)
        ) {
            return $this->error('Too many checkout attempts. Please try again in 15 minutes.', 429);
        }
        try {
            $order = $this->controller()->create(
                Session::cartToken(),
                Session::userId(),
                $draft['input'],
                $quote,
                $draft['access'],
            );
            // Remember the order reference so repeated submissions return the same order.
            $_SESSION['checkout_drafts'][$quote['key']]['reference'] = $order['order_reference'];
            // Keep guest order access in this session, with a limit of 20 saved orders.
            if ($order['user_id'] === null) {
                $_SESSION['order_access'][$order['order_reference']] = $draft['access'];
                while (count($_SESSION['order_access']) > 20) {
                    array_shift($_SESSION['order_access']);
                }
            }
            return new Response('', 303, [
                'Location' => '/order?reference=' . rawurlencode($order['order_reference']),
            ]);
        } catch (\InvalidArgumentException $error) {
            return $this->error($error->getMessage());
        } catch (\PDOException $error) {
            return $this->databaseError($error);
        }
    }

    // Show an order after checking that the current visitor can access it.
    public function order(?string $reference = null): Response
    {
        $reference ??= $_GET['reference'] ?? null;
        if (!is_string($reference) || !preg_match('/^DH-[A-F0-9]{24}$/D', $reference)) {
            return $this->notFound();
        }
        // Load the order, then check its owner or the guest access token.
        $orders = new OrderController($this->db());
        $order = $orders->byReference($reference);
        if (
            !$order ||
            !CheckoutController::canAccess($order, Session::userId(), $_SESSION['order_access'][$reference] ?? null)
        ) {
            return $this->notFound();
        }
        $history = (new \App\Controllers\PaymentRecordsController($this->db()))->forOrder((int) $order['id']);
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $paymentReady = PaymentSettings::ready($config);
        $headers = [];
        if ($paymentReady && $order['status'] === 'pending') {
            // The payment form posts here before redirecting the browser to Paystack.
            $headers['Content-Security-Policy'] =
                Response::CONTENT_SECURITY_POLICY . ' https://' . PaystackClient::CHECKOUT_HOST;
        }
        return new Response(
            View::render('storefront/order', [
                'title' => 'Your order',
                'order' => $order,
                'items' => $orders->items((int) $order['id']),
                'transitions' => $orders->transitionsFor((int) $order['id']),
                'payment_ready' => $paymentReady,
                'payment_history' => $history,
                'payment_confirmed' => \App\Controllers\AdminController::verified($order, $history),
            ]),
            200,
            $headers,
        );
    }

    // Show an unavailable-order page without revealing another customer's details.
    private function notFound(): Response
    {
        return new Response(
            View::render('errors/message', [
                'title' => 'Order unavailable',
                'message' => 'Sign in with the purchasing account or return using your original guest session.',
                'retryPath' => '/track-order',
                'retryLabel' => 'Track an order',
            ]),
            404,
        );
    }
}
