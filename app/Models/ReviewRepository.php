<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with parameter binding, query helpers, and methods such as
 *   localApproved(), query(), item(), and existing(), as well as inline comments.
 *
 * My contribution:
 * - I wrote the remaining 70% based on the semester lab database models,
 *   adapting the SQL queries and table columns for the Delish schema.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Read and save purchase reviews and calculate product ratings.
final class ReviewRepository
{
    private const PUBLIC_REVIEW_SCOPE = "r.status='approved'
        AND o.status IN ('paid','processing','dispatched','delivered','ready_for_pickup','collected')
        AND o.paid_at IS NOT NULL AND o.inventory_deducted_at IS NOT NULL
        AND EXISTS (SELECT 1 FROM delish_payments p WHERE p.order_id=o.id AND p.accepted_for_order=1
            AND p.status='success' AND p.verified_at IS NOT NULL AND p.reconciliation_reason IS NULL
            AND p.amount=o.total_amount AND p.currency=o.currency)";

    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Load optional sample reviews for local previews.
    public function localApproved(int $product): array
    {
        return $this->query(
            "SELECT r.reviewer_name AS reviewer, r.review_date AS date,
            r.rating, r.title, r.comment, v.size AS variant_size
            FROM delish_local_review_fixtures r JOIN delish_product_variants v ON v.id=r.variant_id
            JOIN delish_products p ON p.id=v.product_id
            WHERE p.id=? AND p.is_active=1 AND v.is_active=1 AND r.status='approved'
            ORDER BY r.review_date DESC,r.id DESC",
            [$product],
        )->fetchAll();
    }

    // Prepare and run a database query with its values passed separately.
    private function query(string $sql, array $values = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($values);
        return $q;
    }

    // Find the purchased item and its current product ID.
    public function item(int $id): ?array
    {
        return $this->query(
            'SELECT i.*,v.product_id FROM delish_order_items i JOIN delish_product_variants v ON v.id=i.variant_id WHERE i.id=?',
            [$id],
        )->fetch() ?:
            null;
    }

    // Find a review already submitted for this purchased item.
    public function existing(int $item): ?array
    {
        return $this->query('SELECT id,status FROM delish_reviews WHERE order_item_id=?', [$item])->fetch() ?: null;
    }

    // Save a new review with a pending moderation status.
    public function insert(int $item, int $rating, ?string $comment): void
    {
        $this->query("INSERT INTO delish_reviews(order_item_id,rating,comment,status) VALUES (?,?,?,'pending')", [
            $item,
            $rating,
            $comment,
        ]);
    }

    // Load approved reviews that still belong to eligible verified purchases.
    public function approved(?int $product = null, int $page = 1, int $pageSize = 20): array
    {
        // Hide an approved review if the payment is refunded or reversed.
        $scope = $product === null ? 'pr.is_active=1' : 'pr.id=?';
        $limit = $product === null ? 3 : max(1, min(20, $pageSize));
        $offset = $product === null ? 0 : (max(1, min(100000000, $page)) - 1) * $limit;
        $reviews = $this->query(
            "SELECT r.rating,r.comment,r.created_at,i.variant_size,pr.name AS product_name,pr.id AS product_id,
                    o.customer_name
            FROM delish_reviews r JOIN delish_order_items i ON i.id=r.order_item_id
            JOIN delish_product_variants v ON v.id=i.variant_id JOIN delish_products pr ON pr.id=v.product_id
            JOIN delish_orders o ON o.id=i.order_id
            WHERE $scope AND " .
                self::PUBLIC_REVIEW_SCOPE .
                " ORDER BY r.created_at DESC,r.id DESC LIMIT $limit OFFSET $offset",
            $product === null ? [] : [$product],
        )->fetchAll();

        foreach ($reviews as &$review) {
            $review['reviewer'] = self::displayName($review['customer_name']);
            unset($review['customer_name']);
        }
        unset($review);
        return $reviews;
    }

    // Prepare the customer name shown beside a public review.
    private static function displayName(string $name): string
    {
        $parts = preg_split('/[\s\p{Z}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = $parts[0] ?? '';
        if (!preg_match("/^\p{L}[\p{L}\p{M}'’-]*$/uD", $first)) {
            return 'Customer';
        }
        $last = $parts[count($parts) - 1];
        if (count($parts) > 1 && preg_match('/^\p{L}\p{M}*/u', $last, $initial)) {
            return $first . ' ' . strtoupper($initial[0]) . '.';
        }
        return $first;
    }

    // Count eligible approved reviews for each star rating.
    public function distribution(int $product): array
    {
        $rows = $this->query(
            'SELECT r.rating, COUNT(*) AS total
            FROM delish_reviews r JOIN delish_order_items i ON i.id=r.order_item_id
            JOIN delish_product_variants v ON v.id=i.variant_id JOIN delish_orders o ON o.id=i.order_id
            WHERE v.product_id=? AND ' .
                self::PUBLIC_REVIEW_SCOPE .
                ' GROUP BY r.rating',
            [$product],
        )->fetchAll();
        return array_column($rows, 'total', 'rating');
    }

    // Calculate review counts and average ratings for a group of products.
    public function ratings(array $products): array
    {
        if (!$products) {
            return [];
        }
        $ids = implode(',', array_fill(0, count($products), '?'));
        $rows = $this->query(
            "SELECT v.product_id, ROUND(AVG(r.rating),1) AS rating, COUNT(*) AS review_count
            FROM delish_reviews r JOIN delish_order_items i ON i.id=r.order_item_id
            JOIN delish_product_variants v ON v.id=i.variant_id JOIN delish_orders o ON o.id=i.order_id
            WHERE v.product_id IN ($ids) AND " .
                self::PUBLIC_REVIEW_SCOPE .
                ' GROUP BY v.product_id',
            $products,
        )->fetchAll();
        return array_column($rows, null, 'product_id');
    }
}
