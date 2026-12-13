<?php
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI helped write eligible(), authorized(), scope(), and form() and standardized the
 *   validation checks and explanatory comments across the class.
 *
 * My contribution:
 * - I developed the remaining 50% by adapting the semester lab controller
 *   structure and defining the business rules for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

use App\Services\{ReviewToken};

use PDO;
use App\Models\{ReviewRepository, AdminRepository};

// Check purchase eligibility and ownership before accepting customer reviews.
final class ReviewController
{
    private ReviewRepository $reviews;
    private AdminRepository $orders;
    // Set up review and order records and retain the guest-code signing key.
    public function __construct(private PDO $db, private string $signingKey = '')
    {
        $this->reviews = new ReviewRepository($db);
        $this->orders = new AdminRepository($db);
    }

    // This static method can be called without creating a ReviewController object.
    // $order contains order details and $payments contains its payment attempts.
    // The bool return type means the result is true (eligible) or false (not eligible).
    public static function eligible(array $order, array $payments): bool
    {
        // in_array() checks that the order status is one of the allowed paid or fulfilment states.
        // Its third argument, true, requires matching types as well as values.
        // The && operator also requires verified payment evidence; an allowed status alone is not enough.
        return in_array(
            $order['status'],
            ['paid', 'processing', 'dispatched', 'delivered', 'ready_for_pickup', 'collected'],
            true,
        ) && AdminController::verified($order, $payments);
    }

    // Check the purchasing account or a valid guest review code.
    private function authorized(array $order, int $item, ?int $user, mixed $token): bool
    {
        // For an account purchase, require a signed-in user whose integer ID matches the order owner.
        // Matching an email address alone is not used as proof of ownership.
        if ($order['user_id'] !== null) {
            return $user !== null && (int) $order['user_id'] === $user;
        }
        try {
            // For a guest purchase, validate a signed code bound to this order, item, and customer email.
            // ReviewToken::valid() checks its scope, expiry, and signature, so a guessed item ID is insufficient.
            return (new ReviewToken($this->signingKey))->valid(
                $token,
                (int) $order['id'],
                $item,
                $order['customer_email'],
            );
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    // Load the purchased item and reject reviews without access or an eligible payment.
    private function scope(int $item, ?int $user, mixed $token, bool $lock): array
    {
        $row = $this->reviews->item($item);
        if (!$row) {
            throw new \DomainException('Review unavailable.');
        }
        $order = $this->orders->order((int) $row['order_id'], $lock);
        $payments = $order ? $this->orders->payments((int) $order['id'], $lock) : [];
        if (!$order || !$this->authorized($order, $item, $user, $token) || !self::eligible($order, $payments)) {
            throw new \DomainException('Review unavailable.');
        }
        return $row;
    }

    // Return the purchased item and any review already submitted for it.
    public function form(int $item, ?int $user, mixed $token): array
    {
        $row = $this->scope($item, $user, $token, false);
        return ['item' => $row, 'existing' => $this->reviews->existing($item)];
    }

    // Validate a guest code and return the item it allows the guest to review.
    public function prove(mixed $token): int
    {
        $claims = ReviewToken::claims($token);
        if (!$claims) {
            throw new \DomainException('Review unavailable.');
        }
        $this->scope($claims['item'], null, $token, false);
        return $claims['item'];
    }

    // Validate the rating and comment and save one pending review for the purchased item.
    public function submit(int $item, ?int $user, mixed $token, array $input): void
    {
        $rating = $input['rating'] ?? null;
        $comment = $input['comment'] ?? '';
        if (!is_string($rating) || !preg_match('/^[1-5]$/D', $rating)) {
            throw new \InvalidArgumentException('Choose a rating from 1 to 5.');
        }
        if (
            !is_string($comment) ||
            strlen($comment) > 8000 ||
            !preg_match('/^.{0,2000}$/usD', $comment) ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $comment)
        ) {
            throw new \InvalidArgumentException('Use up to 2,000 characters of plain text for your review.');
        }
        // Keep the eligibility check and review insert in one transaction.
        // The scope() call below locks the order, serialising submissions that follow this same locking path.
        $this->db->beginTransaction();
        try {
            // Check the purchase again before saving the review. It may have been refunded since the form opened.
            $this->scope($item, $user, $token, true);
            // Look for an existing review for this purchased item before inserting another.
            if ($this->reviews->existing($item)) {
                throw new \InvalidArgumentException('A review has already been submitted for this purchased item.');
            }
            // The model inserts the review as pending; it is not automatically published.
            // An administrator must approve it before the public approved-review query can display it.
            $this->reviews->insert($item, (int) $rating, trim($comment) === '' ? null : trim($comment));
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            // The UNIQUE order_item_id constraint is the database backstop against simultaneous duplicate inserts.
            // After rollback, translate MySQL duplicate-key error 1062 into a clear validation message.
            if ($error instanceof \PDOException && ($error->errorInfo[1] ?? null) === 1062) {
                throw new \InvalidArgumentException('A review has already been submitted for this purchased item.');
            }
            throw $error;
        }
    }
}
