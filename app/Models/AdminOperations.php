<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI helped draft query(), report(), payments(), and customers() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 60% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Read sales reports, payment records, and customer information.
final class AdminOperations
{
    public const CUSTOMER_PAGE_SIZE = 10;
    private const TRANSACTION_PAGE_SIZE = 10;

    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Prepare and run a database query with its values passed separately.
    private function query(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    // Calculate sales totals and load transactions for the selected date range.
    public function report(string $from, string $until, ?int $transactionPage = null): array
    {
        $scope = " FROM delish_payments p JOIN delish_orders o ON o.id=p.order_id WHERE p.accepted_for_order=1
            AND p.verified_at IS NOT NULL AND p.reconciliation_reason IS NULL
            AND p.status IN ('success','refunded') AND p.amount=o.total_amount AND p.currency=o.currency
            AND o.status NOT IN ('pending','cancelled','payment_exception')
            AND COALESCE(p.paid_at,p.verified_at)>=? AND COALESCE(p.paid_at,p.verified_at)<?";
        $params = [$from, $until];
        $amounts = "COUNT(*) AS paid_orders, SUM(p.amount*100) AS gross,
            SUM(CASE WHEN p.status='refunded' THEN p.amount*100 ELSE 0 END) AS refunded";
        $totals = $this->query('SELECT ' . $amounts . $scope, $params)->fetch();
        $months = $this->query(
            "SELECT DATE_FORMAT(COALESCE(p.paid_at,p.verified_at),'%Y-%m') AS month," .
                $amounts .
                $scope .
                ' GROUP BY month ORDER BY month',
            $params,
        )->fetchAll();
        $transactionLimit = $transactionPage === null ? 8 : self::TRANSACTION_PAGE_SIZE;
        $transactionLastPage = max(1, (int) ceil($totals['paid_orders'] / $transactionLimit));
        $transactionPage = $transactionPage === null ? null : min($transactionPage, $transactionLastPage);
        $transactionOffset = (($transactionPage ?? 1) - 1) * $transactionLimit;
        $recent = $this->query(
            'SELECT o.id,o.order_reference,p.amount,p.transaction_reference,p.status,p.verified_at' .
                $scope .
                " ORDER BY COALESCE(p.paid_at,p.verified_at) DESC,p.id DESC LIMIT $transactionLimit OFFSET $transactionOffset",
            $params,
        )->fetchAll();
        $category = $this->query(
            "SELECT c.name,SUM(i.unit_price*i.quantity*100) AS amount FROM delish_order_items i
            JOIN delish_product_variants v ON v.id=i.variant_id JOIN delish_products pr ON pr.id=v.product_id
            JOIN delish_categories c ON c.id=pr.category_id JOIN delish_orders o ON o.id=i.order_id JOIN delish_payments p ON p.order_id=o.id
            WHERE p.accepted_for_order=1 AND p.verified_at IS NOT NULL AND p.reconciliation_reason IS NULL
            AND p.status='success' AND p.amount=o.total_amount AND p.currency=o.currency
            AND o.status NOT IN ('pending','cancelled','payment_exception','refunded')
            AND COALESCE(p.paid_at,p.verified_at)>=? AND COALESCE(p.paid_at,p.verified_at)<?
            GROUP BY c.id,c.name ORDER BY amount DESC,c.name",
            $params,
        )->fetchAll();
        return compact('totals', 'months', 'recent', 'category', 'transactionPage', 'transactionLastPage');
    }

    // Find payment records matching the admin search text.
    public function payments(string $search, int $page): array
    {
        $offset = ($page - 1) * 50;
        return $this->query(
            "SELECT p.id,p.transaction_reference,p.amount,p.status,p.verified_at,p.reconciliation_reason,
            o.id AS order_id,o.order_reference
            FROM delish_payments p JOIN delish_orders o ON o.id=p.order_id
            WHERE LOCATE(?,p.transaction_reference)>0 OR LOCATE(?,o.order_reference)>0
            ORDER BY p.id DESC LIMIT 51 OFFSET $offset",
            [$search, $search],
        )->fetchAll();
    }

    // Find customer accounts matching the admin search text.
    public function customers(string $search, int $page): array
    {
        $offset = ($page - 1) * self::CUSTOMER_PAGE_SIZE;
        $limit = self::CUSTOMER_PAGE_SIZE + 1;
        return $this->query(
            "SELECT u.id,u.first_name,u.last_name,u.email,u.phone,u.created_at,
            (SELECT COUNT(*) FROM delish_orders o WHERE o.user_id=u.id) AS order_count
            FROM delish_users u WHERE u.role='customer' AND (LOCATE(?,u.email)>0 OR LOCATE(?,CONCAT(u.first_name,' ',u.last_name))>0)
            ORDER BY u.id DESC LIMIT $limit OFFSET $offset",
            [$search, $search],
        )->fetchAll();
    }

    // Load one customer account for the admin detail page.
    public function customer(int $id): ?array
    {
        return $this->query(
            "SELECT id,first_name,last_name,email,phone,created_at FROM delish_users WHERE role='customer' AND id=?",
            [$id],
        )->fetch() ?:
            null;
    }
}
