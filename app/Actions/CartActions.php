<?php
/*
 * AI Contribution: approximately 50%
 * Independent Contribution: approximately 50%
 *
 * AI-assisted sections:
 * - AI helped combine and adapt the lab-based cart operations into index()
 *   and change(), adding the page responses and request-handling code.
 * - Cart tokens and CSRF protection were handled differently
 *   here because the semester lab had neither. Delish uses a cart token to
 *   identify the cart and a separate CSRF token to help prevent another site
 *   from submitting cart changes.
 * - These methods include form-token checks, input validation, session updates,
 *   and error handling.
 *
 * My contribution:
 * - I used the semester lab's cart operations as a basis and adapted them
 *   to suit the requirements of Delish by Harness.
 * - The lab provided the starting point for adding items, displaying the cart,
 *   counting items, removing items, and changing quantities.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{CatalogueUrl, Database, ErrorHandler, Response, Session, View};
use App\Controllers\OrderController;
use App\Services\{PaymentSettings};
use App\Controllers\CartController;

// Handle the cart page and submitted cart changes.
final class CartActions
{
    // Create the cart controller using the configured database connection.
    private function controller(): CartController
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return new CartController(Database::connect($config['database']));
    }

    // Load the cart, count its items, and show the shopping cart page.
    public function index(): Response
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        try {
            // Use the cart token from this browser to load its cart.
            $token = Session::cartToken();
            $db = Database::connect($config['database']);
            $cart = (new CartController($db))->contents($token, Session::userId());
            $deliveryAvailable = $cart['items'] && (new OrderController($db))->zones() !== [];
        } catch (\PDOException $error) {
            return $this->unavailable($error, '/cart');
        }
        Session::cartCookie($token);
        // Keep the cart badge in step with the quantities loaded from the database.
        $count = array_sum(array_column($cart['items'], 'quantity'));
        $_SESSION['cart_count'] = $count;
        return new Response(
            View::render('storefront/cart', [
                'title' => 'Shopping cart | Delish by Harness',
                'cart' => $cart,
                'itemCount' => $count,
                'deliveryAvailable' => $deliveryAvailable,
                'pickupAvailable' => trim(\App\Controllers\ContentController::pickup($config)) !== '',
                'paymentChannels' => PaymentSettings::ready($config) ? PaymentSettings::load($config)['channels'] : [],
            ]),
        );
    }

    // Check the submitted form and ask the controller to change the cart.
    public function change(): Response
    {
        // Only accept a return address recognised as a shop or product page.
        $returnPath = CatalogueUrl::cartReturnPath($_POST['back'] ?? null);
        // Check the form token before allowing any cart changes.
        if (!Session::validCsrf($_POST['csrf'] ?? null)) {
            return new Response(
                View::render('errors/message', [
                    'title' => 'Form expired',
                    'message' => 'Reload the page and try again.',
                ]),
                403,
            );
        }
        try {
            $action = $_POST['action'] ?? '';
            if (!is_string($action) || !in_array($action, ['add', 'set', 'remove', 'clear'], true)) {
                throw new \InvalidArgumentException('Invalid cart action.');
            }
            $token = Session::cartToken();
            // Clearing removes everything; other actions apply to one product variant.
            if ($action === 'clear') {
                $this->controller()->clear($token, Session::userId());
                $_SESSION['cart_count'] = 0;
            } else {
                // Check the item ID and quantity before passing them to the cart controller.
                $variant = CartController::positive($_POST['variant_id'] ?? null, 999999999999999999);
                $quantity = $action === 'remove' ? 1 : CartController::positive($_POST['quantity'] ?? null);
                $_SESSION['cart_count'] = $this->controller()->change(
                    $token,
                    Session::userId(),
                    $variant,
                    $quantity,
                    $action,
                );
            }
            Session::cartCookie($token);
            // Save a short confirmation message for the page shown after the redirect.
            Session::flash(
                match ($action) {
                    'add' => 'Added to your cart.',
                    'remove' => 'Item removed.',
                    'clear' => 'Your cart was cleared.',
                    default => 'Quantity updated.',
                },
            );
            return new Response('', 303, ['Location' => $returnPath ?? '/cart']);
        } catch (\InvalidArgumentException $error) {
            return new Response(
                View::render('errors/message', [
                    'title' => 'Cart not updated',
                    'message' => $error->getMessage(),
                    'retryPath' => $returnPath ?? '/cart',
                    'retryLabel' => 'Go back',
                ]),
                422,
            );
        } catch (\PDOException $error) {
            return $this->unavailable($error, $returnPath ?? '/cart');
        }
    }

    // Record the database error and show a cart page with a retry link.
    private function unavailable(\PDOException $error, string $retryPath): Response
    {
        ErrorHandler::report($error);
        return new Response(
            View::render('errors/message', [
                'title' => 'Cart temporarily unavailable',
                'message' => 'Return to the page and check your cart before trying again.',
                'retryPath' => $retryPath,
                'retryLabel' => 'Try again',
            ]),
            503,
        );
    }
}
