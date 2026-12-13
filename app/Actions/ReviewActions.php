<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the file, helping structure config(), controller(), page(), and unavailable() and adding
 *   input checks, error responses, and plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 70% based on the semester lab action handlers
 *   and adapted the page flows and form handling for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{Database, RateLimiter, Response, Session, View};
use App\Controllers\ReviewController;

// Handle purchase verification and the forms used to submit reviews.
final class ReviewActions
{
    // Load the app settings used for database access and review signing.
    private function config(): array
    {
        return require dirname(__DIR__, 2) . '/config/app.php';
    }

    // Create the review controller with the database and guest-code signing key.
    private function controller(): ReviewController
    {
        $config = $this->config();
        return new ReviewController(Database::connect($config['database']), $config['review_signing_key']);
    }

    // Show a review page and ask search engines not to list it.
    private function page(string $template, array $data = [], int $status = 200): Response
    {
        return new Response(View::render('reviews/' . $template, $data), $status, [
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    // Show an unavailable-review message when the purchase cannot be accessed or reviewed.
    private function unavailable(): Response
    {
        return new Response(
            View::render('errors/message', [
                'title' => 'Review unavailable',
                'message' =>
                    'Sign in with the purchasing account or use a valid guest verification code. Reviews require an eligible verified purchase.',
            ]),
            404,
            ['X-Robots-Tag' => 'noindex, nofollow'],
        );
    }

    // Show a form-expired error when the form token is invalid.
    private function forbidden(): Response
    {
        return new Response(
            View::render('errors/message', [
                'title' => 'Form expired',
                'message' => 'Reload the page and try again.',
            ]),
            403,
        );
    }

    // Check whether this IP address has reached the attempt limit in 15 minutes.
    private function limited(string $scope, int $maximum): bool
    {
        return !RateLimiter::allow($scope, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $maximum, 900);
    }

    // Show the form for entering a guest purchase verification code.
    public function guest(): Response
    {
        return $this->page('guest', ['title' => 'Verify your purchase']);
    }

    // Check the guest code and save valid proof in this browser session.
    public function prove(): Response
    {
        if (!Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->forbidden();
        }
        if ($this->limited('review-proof-ip', 20)) {
            return new Response(
                View::render('errors/message', [
                    'title' => 'Please try again later',
                    'message' => 'Too many verification attempts. Please try again in 15 minutes.',
                ]),
                429,
            );
        }
        try {
            $token = is_string($_POST['proof'] ?? null) ? trim($_POST['proof']) : null;
            $item = $this->controller()->prove($token);
            // Keep valid guest proof for this purchased item, with a limit of 20 saved proofs.
            $_SESSION['review_proofs'][$item] = $token;
            while (count($_SESSION['review_proofs']) > 20) {
                array_shift($_SESSION['review_proofs']);
            }
            return new Response('', 303, ['Location' => '/review?item=' . $item]);
        } catch (\DomainException) {
            return $this->unavailable();
        }
    }

    // Read a valid purchased-item ID from the page address or submitted form.
    private function item(): ?int
    {
        $item = $_GET['item'] ?? ($_POST['item'] ?? null);
        return is_string($item) && preg_match('/^[1-9][0-9]{0,17}$/D', $item) ? (int) $item : null;
    }

    // Show the review form only for a purchase the visitor is allowed to review.
    public function form(): Response
    {
        $item = $this->item();
        if ($item === null) {
            return $this->unavailable();
        }
        try {
            return $this->page(
                'form',
                $this->controller()->form($item, Session::userId(), $_SESSION['review_proofs'][$item] ?? null) + [
                    'title' => 'Review your purchase',
                    'error' => null,
                    'input' => [],
                ],
            );
        } catch (\DomainException) {
            return $this->unavailable();
        }
    }

    // Check the review form and submit it for admin moderation.
    public function submit(): Response
    {
        if (!Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->forbidden();
        }
        // Limit submissions by both IP address and browser session to reduce repeated attempts.
        if (
            $this->limited('review-submit-ip', 20) ||
            !RateLimiter::allow('review-submit-session', session_id(), 10, 900)
        ) {
            return new Response(
                View::render('errors/message', [
                    'title' => 'Please try again later',
                    'message' => 'Too many review attempts. Please try again in 15 minutes.',
                ]),
                429,
            );
        }
        $item = $this->item();
        if ($item === null) {
            return $this->unavailable();
        }
        try {
            $this->controller()->submit($item, Session::userId(), $_SESSION['review_proofs'][$item] ?? null, $_POST);
            // Discard the saved guest proof after a successful submission.
            unset($_SESSION['review_proofs'][$item]);
            Session::flash('Thank you. Your review is awaiting moderation.');
            return new Response('', 303, ['Location' => '/shop']);
        } catch (\DomainException) {
            return $this->unavailable();
        } catch (\InvalidArgumentException $error) {
            try {
                $data = $this->controller()->form($item, Session::userId(), $_SESSION['review_proofs'][$item] ?? null);
            } catch (\DomainException) {
                return $this->unavailable();
            }
            return $this->page(
                'form',
                $data + [
                    'title' => 'Review your purchase',
                    'error' => $error->getMessage(),
                    // Keep only text rating and comment values when redisplaying an invalid form.
                    'input' => array_filter(
                        array_intersect_key($_POST, ['rating' => true, 'comment' => true]),
                        'is_string',
                    ),
                ],
                422,
            );
        }
    }
}
