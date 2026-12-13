<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI primarily wrote authenticate() and manage(). I used AI because these
 *   methods were slightly more complex and included security features, such as
 *   creating a cart token with random_bytes() and converting it to text with bin2hex().
 * - I wrote the first few comments. AI followed my language and style to write
 *   the remaining comments.

 *
 * My contribution:
 * - I wrote the remaining 60% of the code and the first few comments.
 * - I handled those parts myself because I considered mistakes in those parts less costly than mistakes
 *   in the authentication and account security code.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{Database, RateLimiter, Response, Session, View};
use App\Controllers\OrderController;
use App\Controllers\CartController;
use App\Controllers\AccountController;

// Handles signing in, creating accounts, account settings, and signing out.
final class AccountActions
{
    // Connect to the database using the app settings.
    private function db(): \PDO
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return Database::connect($config['database']);
    }

    // Send the browser to another page.
    private function redirect(string $path): Response
    {
        return new Response('', 303, ['Location' => $path]);
    }

    // Show an error page with the given message and response status.
    private function error(string $message, int $status): Response
    {
        return new Response(
            View::render('errors/message', ['title' => 'Unable to continue', 'message' => $message]),
            $status,
        );
    }

    // Show the sign-in form.
    public function loginForm(): Response
    {
        return $this->form('login');
    }

    // Show the form for creating an account.
    public function registerForm(): Response
    {
        return $this->form('register');
    }

    // Show either account form, including any error and submitted values.
    private function form(string $mode, ?string $error = null, int $status = 200): Response
    {
        return new Response(
            View::render('account/auth', [
                'title' => $mode === 'login' ? 'Sign in' : 'Create an account',
                'mode' => $mode,
                'error' => $error,
                'input' => $_POST,
                'next' => $this->destination($_POST['next'] ?? ($_GET['next'] ?? null)),
            ]),
            $status,
        );
    }

    // Process a submitted sign-in form.
    public function login(): Response
    {
        return $this->authenticate('login');
    }

    // Process a submitted account registration form.
    public function register(): Response
    {
        return $this->authenticate('register');
    }

    // Share the checks and sign-in steps used by both account forms.
    private function authenticate(string $mode): Response
    {
        // Check the form token to help prevent another site from submitting this form.
        if (!Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->error('Your form expired. Reload the page and try again.', 403);
        }
        // Limit attempts by both network address and email address.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
        if (!RateLimiter::allow($mode . '-ip', $ip, 30) || !RateLimiter::allow($mode . '-email', $email, 10)) {
            return $this->form($mode, 'Too many attempts. Please try again in 15 minutes.', 429);
        }
        try {
            if ($mode === 'register' && ($_POST['confirm_password'] ?? null) !== ($_POST['password'] ?? null)) {
                throw new \InvalidArgumentException('The passwords must match.');
            }
            $db = $this->db();
            $auth = new AccountController($db);
            $id = $mode === 'login' ? $auth->login($_POST) : $auth->register($_POST);
            // Combine the guest cart with the account cart and create a new cart token.
            $token = bin2hex(random_bytes(32));
            $adjusted = (new CartController($db))->merge(Session::cartToken(), $id, $token);
            // Remember the signed-in customer and their cart in this browser.
            Session::login($id, $auth->sessionVersion);
            Session::cartCookie($token);
            Session::flash(
                $mode === 'register' && !$adjusted
                    ? 'Your account is ready.'
                    : ($adjusted
                        ? 'You are signed in. Cart quantities were adjusted to current availability; expired or unavailable items were removed.'
                        : 'You are signed in. Your saved and guest carts have been combined.'),
            );
            return $this->redirect($this->destination($_POST['next'] ?? null));
        } catch (\InvalidArgumentException $error) {
            return $this->form($mode, $error->getMessage(), 422);
        }
    }

    // Only allow redirects to these account and shopping pages.
    private function destination(mixed $path): string
    {
        return in_array($path, ['/account', '/account/settings', '/checkout', '/cart'], true) ? $path : '/account';
    }

    // Show the signed-in customer and their order history.
    public function account(): Response
    {
        $id = Session::userId();
        if ($id === null) {
            return $this->redirect('/login');
        }
        $db = $this->db();
        $user = (new AccountController($db))->user($id);
        // Ignore order filters that are not in the allowed list.
        $status = $_GET['status'] ?? '';
        if (!is_string($status) || !in_array($status, OrderController::CUSTOMER_FILTERS, true)) {
            $status = '';
        }
        return new Response(
            View::render('account/index', [
                'title' => 'Your account',
                'user' => $user,
                'history' => (new OrderController($db))->customerOrders($id, $status, $this->requestedPage()),
                'status' => $status,
            ]),
        );
    }

    // Use the requested page number, or page 1 if it is missing or invalid.
    private function requestedPage(): int
    {
        return filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 1000000],
        ]) ?:
            1;
    }

    // Show the account settings page.
    public function settings(): Response
    {
        return $this->manage();
    }

    // Save changes submitted from the account settings page.
    public function saveSettings(): Response
    {
        return $this->manage(true);
    }

    // Load account details and, when requested, save profile or password changes.
    private function manage(bool $save = false): Response
    {
        $path = '/account/settings';
        $id = Session::userId();
        if ($id === null) {
            return $this->redirect('/login?next=' . rawurlencode($path));
        }
        // Check the form token before saving any account changes.
        if ($save && !Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->error('Your form expired. Reload and try again.', 403);
        }
        $db = $this->db();
        $auth = new AccountController($db);
        $user = $auth->user($id);
        $error = null;
        if ($save) {
            try {
                if (($_POST['action'] ?? '') === 'password') {
                    if (!RateLimiter::allow('change-password', (string) $id, 10)) {
                        return $this->error('Too many attempts. Try again in 15 minutes.', 429);
                    }
                    // Keep this browser signed in with the updated session version.
                    Session::login($id, $auth->changePassword($id, $user['email'], $_POST));
                    Session::flash('Password changed. Other sessions have been signed out.');
                } elseif (($_POST['action'] ?? '') === 'profile') {
                    $auth->updateProfile($id, $_POST);
                    Session::flash('Profile updated.');
                } else {
                    throw new \InvalidArgumentException('Choose a valid account action.');
                }
                return $this->redirect($path);
            } catch (\InvalidArgumentException $failure) {
                $error = $failure->getMessage();
            }
        }
        return new Response(
            View::render('account/settings', [
                'title' => 'Account settings',
                'user' => $user,
                'error' => $error,
            ]),
            $error ? 422 : 200,
        );
    }

    // Sign the customer out and give the browser a fresh guest cart.
    public function logout(): Response
    {
        // Check the form token to help prevent another site from submitting this form.
        if (!Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->error('Your form expired. Reload the page and try again.', 403);
        }
        Session::logout();
        Session::cartCookie(bin2hex(random_bytes(32)));
        Session::flash('You are signed out. Your account cart is saved for your next sign-in.');
        return $this->redirect('/');
    }
}
