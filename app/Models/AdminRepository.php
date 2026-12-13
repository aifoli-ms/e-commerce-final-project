<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped draft query(), actor(), row(), and listing() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 70% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Read and save store records used by the administration pages.
final class AdminRepository
{
    private const ORDER_PAGE_SIZE = 10;

    private const TABLES = [
        'category' => 'delish_categories',
        'product' => 'delish_products',
        'variant' => 'delish_product_variants',
        'zone' => 'delish_delivery_zones',
        'location' => 'delish_delivery_locations',
    ];
    private const COLUMNS = [
        'category' => ['name', 'description'],
        'product' => ['category_id', 'name', 'description', 'image_url', 'is_active', 'storefront_details'],
        'variant' => ['product_id', 'sku', 'size', 'price', 'stock_quantity', 'low_stock_threshold', 'is_active'],
        'zone' => ['zone_name', 'delivery_fee', 'is_active'],
        'location' => ['zone_id', 'name', 'estimate_days_max', 'is_active'],
    ];
    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Prepare and run a database query with its values passed separately.
    private function query(string $sql, array $values = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($values);
        return $q;
    }

    // Load the account performing an admin action, optionally locking its record.
    public function actor(int $id, bool $lock = false): ?array
    {
        return $this->query(
            'SELECT id,first_name,email,role FROM delish_users WHERE id=?' . ($lock ? ' FOR UPDATE' : ''),
            [$id],
        )->fetch() ?:
            null;
    }

    // Load one record from an allowed management section.
    public function row(string $kind, int $id, bool $lock = false): ?array
    {
        $table = self::TABLES[$kind] ?? throw new \InvalidArgumentException('Invalid record type.');
        return $this->query("SELECT * FROM $table WHERE id=?" . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?: null;
    }

    // Load a page of management records using the selected filters.
    public function listing(string $kind, int $page, array $options = []): array
    {
        $table = self::TABLES[$kind] ?? throw new \InvalidArgumentException('Invalid record type.');
        $pageSize = $kind === 'location' ? 10 : 50;
        $from = " FROM $table r";
        $fields = 'r.*';
        $conditions = [];
        $params = [];
        if ($kind === 'product' || $kind === 'variant') {
            if ($kind === 'product') {
                $from .=
                    ' JOIN delish_categories c ON c.id=r.category_id LEFT JOIN (SELECT product_id,
                    COUNT(*) AS variants,SUM(CASE WHEN is_active=1 THEN a.available_quantity ELSE 0 END) AS stock
                    FROM delish_product_variants v JOIN (' .
                    InventoryRepository::AVAILABILITY_SQL .
                    ') a ON a.variant_id=v.id GROUP BY product_id) i ON i.product_id=r.id';
                $fields .= ',c.name AS category_name,COALESCE(i.variants,0) AS variants,COALESCE(i.stock,0) AS stock';
                $stock = 'COALESCE(i.stock,0)';
                $threshold = '5';
                $category = 'r.category_id';
                $active = 'r.is_active=1';
                $name = 'r.name';
            } else {
                $from .=
                    ' JOIN delish_products p ON p.id=r.product_id JOIN (' .
                    InventoryRepository::AVAILABILITY_SQL .
                    ') a ON a.variant_id=r.id';
                $fields .=
                    ',p.name AS product_name,(p.is_active AND r.is_active) AS is_sellable,a.available_quantity,a.reserved_quantity';
                $stock = 'a.available_quantity';
                $threshold = 'r.low_stock_threshold';
                $category = 'p.category_id';
                $active = 'r.is_active=1 AND p.is_active=1';
                $name = "CONCAT_WS(' ',p.name,r.sku,r.size)";
                if (!empty($options['product'])) {
                    $conditions[] = 'r.product_id=?';
                    $params[] = $options['product'];
                }
            }
            if (!empty($options['search'])) {
                $conditions[] = "LOCATE(?,$name)>0";
                $params[] = $options['search'];
            }
            if (!empty($options['category'])) {
                $conditions[] = "$category=?";
                $params[] = $options['category'];
            }
            $condition = match ($options['availability'] ?? '') {
                'active' => $active,
                'inactive' => "NOT ($active)",
                'out' => "($active) AND $stock=0",
                'low' => "($active) AND $stock BETWEEN 1 AND $threshold",
                'discrepancy' => $kind === 'variant' ? 'a.reserved_quantity > a.physical_quantity' : '',
                'in' => "($active) AND $stock>0",
                default => '',
            };
            if ($condition !== '') {
                $conditions[] = $condition;
            }
        }
        if ($kind === 'location') {
            $from .= ' JOIN delish_delivery_zones z ON z.id=r.zone_id';
            $fields .= ',z.zone_name,z.zone_number,z.is_active AS zone_active';
            if (!empty($options['search'])) {
                $conditions[] = 'LOCATE(?,r.name)>0';
                $params[] = $options['search'];
            }
        }
        $sort =
            $kind === 'zone'
                ? 'r.zone_number IS NULL,r.zone_number,r.id'
                : ($kind === 'location'
                    ? 'r.name,r.id'
                    : 'r.id DESC');
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $count = (int) $this->query('SELECT COUNT(*)' . $from . $where, $params)->fetchColumn();
        $lastPage = max(1, (int) ceil($count / $pageSize));
        if ($kind === 'location') {
            $page = min($page, $lastPage);
        }
        $offset = ($page - 1) * $pageSize;

        return [
            'rows' => $this->query(
                "SELECT $fields" . $from . $where . " ORDER BY $sort LIMIT $pageSize OFFSET $offset",
                $params,
            )->fetchAll(),
            'count' => $count,
            'page' => $page,
            'lastPage' => $lastPage,
            'offset' => $offset,
        ];
    }

    // List category IDs and names for admin forms.
    public function categories(): array
    {
        return $this->query('SELECT id,name FROM delish_categories ORDER BY name,id')->fetchAll();
    }

    // List product IDs and names for admin forms.
    public function products(): array
    {
        return $this->query('SELECT id,name FROM delish_products ORDER BY name,id')->fetchAll();
    }

    // List the numbered delivery zones.
    public function numberedZones(): array
    {
        return $this->query(
            'SELECT id,zone_name,zone_number FROM delish_delivery_zones WHERE zone_number IS NOT NULL ORDER BY zone_number',
        )->fetchAll();
    }

    // Insert a new management record or update an existing one.
    public function save(string $kind, ?int $id, array $data): int
    {
        $table = self::TABLES[$kind];
        $columns = self::COLUMNS[$kind];
        $values = array_map(fn($column) => $data[$column], $columns);
        if ($id === null) {
            $this->query(
                "INSERT INTO $table (" .
                    implode(',', $columns) .
                    ') VALUES (' .
                    implode(',', array_fill(0, count($columns), '?')) .
                    ')',
                $values,
            );
            return (int) $this->db->lastInsertId();
        }
        $values[] = $id;
        $this->query(
            "UPDATE $table SET " . implode(',', array_map(fn($column) => $column . '=?', $columns)) . ' WHERE id=?',
            $values,
        );
        return $id;
    }

    // Check whether any product still belongs to a category.
    public function categoryUsed(int $id): bool
    {
        return (bool) $this->query('SELECT id FROM delish_products WHERE category_id=? LIMIT 1', [$id])->fetch();
    }

    // Delete the category record after the controller has checked that deletion is allowed.
    public function deleteCategory(int $id): void
    {
        $this->query('DELETE FROM delish_categories WHERE id=?', [$id]);
    }

    // Record who performed an admin action and the details of the change.
    public function audit(int $actor, string $action, string $entity, int $id, array $details): void
    {
        $this->query(
            'INSERT INTO delish_admin_audit_logs(actor_id,action,entity,entity_id,details) VALUES (?,?,?,?,?)',
            [$actor, $action, $entity, $id, json_encode($details, JSON_THROW_ON_ERROR)],
        );
    }

    // Count the records used in the admin dashboard totals.
    public function dashboard(): array
    {
        return $this->query(
            "SELECT
            (SELECT COUNT(*) FROM delish_products WHERE is_active=1) AS products,
            (SELECT COUNT(*) FROM delish_users WHERE role='customer') AS customers,
            (SELECT COUNT(*) FROM delish_orders) AS orders,
            (SELECT COUNT(*) FROM delish_orders WHERE status='pending') AS pending,
            (SELECT COUNT(*) FROM delish_orders WHERE status='payment_exception') AS exceptions,
            (SELECT COUNT(*) FROM delish_orders WHERE status IN ('delivered','collected')) AS completed,
            (SELECT COUNT(*) FROM delish_orders o JOIN delish_payments p ON p.order_id=o.id WHERE p.accepted_for_order=1
              AND p.status='success' AND p.verified_at IS NOT NULL AND p.reconciliation_reason IS NULL
              AND p.amount=o.total_amount AND p.currency=o.currency) AS paid,
            (SELECT COUNT(*) FROM delish_product_variants v JOIN delish_products p ON p.id=v.product_id JOIN (" .
                InventoryRepository::AVAILABILITY_SQL .
                ") a ON a.variant_id=v.id
              WHERE v.is_active=1 AND p.is_active=1 AND a.available_quantity BETWEEN 1 AND v.low_stock_threshold) AS low_stock,
            (SELECT COUNT(*) FROM delish_product_variants v JOIN delish_products p ON p.id=v.product_id JOIN (" .
                InventoryRepository::AVAILABILITY_SQL .
                ") a ON a.variant_id=v.id
              WHERE v.is_active=1 AND p.is_active=1 AND a.available_quantity=0) AS out_stock",
        )->fetch();
    }

    // Load matching orders and the information needed to move between pages.
    public function orders(?string $status, string $search, int $page): array
    {
        $where = [];
        $values = [];
        if ($status !== null) {
            $where[] = 'status=?';
            $values[] = $status;
        }
        if ($search !== '') {
            $where[] = "(order_reference LIKE ? ESCAPE '!' OR customer_email LIKE ? ESCAPE '!')";
            $like = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $values[] = $like;
            $values[] = $like;
        }
        $filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $count = (int) $this->query('SELECT COUNT(*) FROM delish_orders' . $filter, $values)->fetchColumn();
        $lastPage = max(1, (int) ceil($count / self::ORDER_PAGE_SIZE));
        $page = min($page, $lastPage);
        $limit = self::ORDER_PAGE_SIZE;
        $offset = ($page - 1) * $limit;
        return [
            'rows' => $this->query(
                'SELECT id,order_reference,customer_name,total_amount,fulfilment_method,status,created_at FROM delish_orders' .
                    $filter .
                    " ORDER BY id DESC LIMIT $limit OFFSET $offset",
                $values,
            )->fetchAll(),
            'count' => $count,
            'page' => $page,
            'lastPage' => $lastPage,
        ];
    }

    // Load one order, optionally locking it before changes.
    public function order(int $id, bool $lock = false): ?array
    {
        return $this->query('SELECT * FROM delish_orders WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?:
            null;
    }

    // Load the products and quantities recorded on an order.
    public function orderItems(int $id): array
    {
        return $this->query(
            'SELECT id,product_name,variant_size,sku_snapshot,line_subtotal,unit_price,quantity FROM delish_order_items WHERE order_id=? ORDER BY id',
            [$id],
        )->fetchAll();
    }

    // Load payment attempts for an order, optionally locking their records.
    public function payments(int $id, bool $lock = false): array
    {
        return $this->query(
            'SELECT id,transaction_reference,amount,currency,payment_method,status,accepted_for_order,verified_at,reconciliation_reason,provider_amount,provider_currency,initialization_state FROM delish_payments WHERE order_id=? ORDER BY id' .
                ($lock ? ' FOR UPDATE' : ''),
            [$id],
        )->fetchAll();
    }

    // Load the recorded admin status changes for an order.
    public function history(int $id): array
    {
        return $this->query(
            "SELECT action,details,created_at FROM delish_admin_audit_logs WHERE entity='order' AND entity_id=? AND action='transition' ORDER BY id DESC LIMIT 50",
            [$id],
        )->fetchAll();
    }

    // Save the order status selected by the controller.
    public function transition(int $id, string $status): void
    {
        $this->query('UPDATE delish_orders SET status=? WHERE id=?', [$status, $id]);
    }

    // Load reviews with the selected moderation status and count matching reviews.
    public function reviews(string $status, int $page): array
    {
        $offset = ($page - 1) * 50;
        return [
            'rows' => $this->query(
                'SELECT r.*,i.product_name,o.order_reference FROM delish_reviews r JOIN delish_order_items i ON i.id=r.order_item_id JOIN delish_orders o ON o.id=i.order_id WHERE r.status=? ORDER BY r.id DESC LIMIT 50 OFFSET ' .
                    $offset,
                [$status],
            )->fetchAll(),
            'count' => (int) $this->query('SELECT COUNT(*) FROM delish_reviews WHERE status=?', [
                $status,
            ])->fetchColumn(),
        ];
    }

    // Load one review, optionally locking it before moderation.
    public function review(int $id, bool $lock = false): ?array
    {
        return $this->query('SELECT * FROM delish_reviews WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?:
            null;
    }

    // Find the order belonging to a purchased item.
    public function reviewOrder(int $item): int
    {
        return (int) $this->query('SELECT order_id FROM delish_order_items WHERE id=?', [$item])->fetchColumn();
    }

    // Save the moderation status selected by the controller.
    public function moderate(int $id, string $status): void
    {
        $this->query('UPDATE delish_reviews SET status=? WHERE id=?', [$status, $id]);
    }

    // Take a database lock so two requests cannot provision an administrator at the same time.
    public function provisionLock(): bool
    {
        return (int) $this->query(
            "SELECT GET_LOCK(CONCAT('delish-admin-',SUBSTRING(SHA2(DATABASE(),256),1,48)),5)",
        )->fetchColumn() === 1;
    }

    // Release the administrator-provisioning lock.
    public function releaseProvisionLock(): void
    {
        $this->query("SELECT RELEASE_LOCK(CONCAT('delish-admin-',SUBSTRING(SHA2(DATABASE(),256),1,48)))");
    }

    // Check whether an administrator account already exists.
    public function hasAdmin(): bool
    {
        return (bool) $this->query("SELECT id FROM delish_users WHERE role='admin' LIMIT 1")->fetch();
    }

    // Insert a new administrator account using an already-hashed password.
    public function createAdmin(string $first, string $last, string $email, string $hash): int
    {
        $this->query(
            "INSERT INTO delish_users(first_name,last_name,email,password_hash,role) VALUES (?,?,?,?,'admin')",
            [$first, $last, $email, $hash],
        );
        return (int) $this->db->lastInsertId();
    }
}
