<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with parameter binding, query helpers, and methods such as
 *   categories(), products(), page(), and sizes(), as well as inline comments.
 *
 * My contribution:
 * - I wrote the remaining 70% based on the semester lab database models,
 *   adapting the SQL queries and table columns for the Delish schema.
 */
declare(strict_types=1);

namespace App\Models;

use App\Core\CatalogueUrl;
use PDO;

// Read products, categories, pack options, and availability for the shop.
final class Catalogue
{
    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}

    // Load categories that contain active products and prepare their display names.
    public function categories(): array
    {
        $categories = $this->db
            ->query(
                'SELECT c.id, c.name, c.description, COUNT(p.id) AS product_count
            FROM delish_categories c JOIN delish_products p ON p.category_id=c.id AND p.is_active=1
            GROUP BY c.id, c.name, c.description ORDER BY c.name',
            )
            ->fetchAll();
        $slugs = array_map(
            static fn(array $item): string => CatalogueUrl::slug(
                $item['name'] === 'Cereal' ? 'Cereals' : $item['name'],
            ),
            $categories,
        );
        $counts = array_count_values($slugs);
        foreach ($categories as $index => &$category) {
            $slug = $slugs[$index];
            $category['label'] = $category['name'] === 'Cereal' ? 'Cereals' : $category['name'];
            $category['slug'] =
                $slug !== '' && $counts[$slug] === 1 && !ctype_digit($slug) ? $slug : (string) $category['id'];
        }
        return $categories;
    }

    // Load active products with their starting prices and availability.
    public function products(?int $category = null, string $search = ''): array
    {
        $sql =
            'SELECT p.id, p.name, p.image_url, p.storefront_details, p.category_id, c.name AS category_name,
            (SELECT MIN(v.price) FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1) AS starting_price,
            (SELECT IF(COUNT(*)=1, MIN(v.size), NULL) FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1) AS single_size,
            (SELECT IF(COUNT(*)=1, MIN(v.id), NULL) FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1) AS single_variant_id,
            EXISTS(SELECT 1 FROM delish_product_variants v JOIN (' .
            InventoryRepository::AVAILABILITY_SQL .
            ') a ON a.variant_id=v.id WHERE v.product_id=p.id AND v.is_active=1 AND a.available_quantity>0) AS in_stock
            FROM delish_products p JOIN delish_categories c ON c.id=p.category_id WHERE p.is_active=1';
        $parameters = [];
        if ($category !== null) {
            $sql .= ' AND p.category_id=?';
            $parameters[] = $category;
        }
        if ($search !== '') {
            $sql .= ' AND (LOCATE(?, p.name)>0 OR LOCATE(?, c.name)>0 OR EXISTS (
                SELECT 1 FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1 AND LOCATE(?, v.size)>0))';
            array_push($parameters, $search, $search, $search);
        }
        $statement = $this->db->prepare($sql . ' ORDER BY p.name, p.id');
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    // Load one page of products that match the search, price, size, stock, and sorting options.
    public function page(?int $category, array $filters, int $page, int $perPage): array
    {
        $conditions = ['v.is_active=1'];
        $params = [];
        foreach (['min' => 'v.price >= ?', 'max' => 'v.price <= ?', 'size' => 'v.size = ?'] as $key => $condition) {
            if ($filters[$key] !== '') {
                $conditions[] = $condition;
                $params[] = $filters[$key];
            }
        }
        $variantParams = $params;
        $variantFilter = count($conditions) > 1;
        if ($filters['stock'] === 'in') {
            $conditions[] = 'a.available_quantity > 0';
            $variantFilter = true;
        }
        $join = $variantFilter ? 'JOIN' : 'LEFT JOIN';
        $where = ' WHERE p.is_active=1';
        $from =
            " FROM delish_products p JOIN delish_categories c ON c.id=p.category_id
            $join (SELECT v.product_id, MIN(v.price) AS starting_price,
                MAX(a.available_quantity>0) AS in_stock
                FROM delish_product_variants v JOIN (" .
            InventoryRepository::AVAILABILITY_SQL .
            ') a ON a.variant_id=v.id WHERE ' .
            implode(' AND ', $conditions) .
            ' GROUP BY v.product_id) matched ON matched.product_id=p.id';
        if ($category !== null) {
            $where .= ' AND p.category_id=?';
            $params[] = $category;
        }
        if ($filters['stock'] === 'out') {
            $where .=
                ' AND NOT EXISTS (SELECT 1 FROM delish_product_variants v JOIN (' .
                InventoryRepository::AVAILABILITY_SQL .
                ') a ON a.variant_id=v.id WHERE v.product_id=p.id AND v.is_active=1 AND a.available_quantity>0)';
        }
        if ($filters['q'] !== '') {
            $where .= " AND (LOCATE(?, p.name)>0 OR LOCATE(?, IF(c.name='Cereal','Cereals',c.name))>0 OR LOCATE(?, p.description)>0 OR EXISTS (
                SELECT 1 FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1 AND LOCATE(?, v.size)>0))";
            array_push($params, ...array_fill(0, 4, $filters['q']));
        }
        $order = match ($filters['sort']) {
            'available_first' => 'COALESCE(matched.in_stock, 0) DESC, p.name ASC',
            'price_asc' => 'matched.starting_price IS NULL, matched.starting_price ASC, p.name',
            'price_desc' => 'matched.starting_price IS NULL, matched.starting_price DESC, p.name',
            'newest' => 'p.created_at DESC, p.id DESC',
            'name_desc' => 'p.name DESC',
            default => 'p.name ASC',
        };
        $count = $this->db->prepare('SELECT COUNT(*)' . $from . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $page = min($page, max(1, (int) ceil($total / $perPage)));
        $offset = ($page - 1) * $perPage;
        $query = $this->db->prepare(
            'SELECT p.id, p.name, p.image_url, p.storefront_details, c.name AS category_name,
            (SELECT COUNT(*) FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1) AS active_variant_count,
            matched.starting_price, COALESCE(matched.in_stock,0) AS in_stock' .
                $from .
                $where .
                " ORDER BY $order, p.id LIMIT $perPage OFFSET $offset",
        );
        $query->execute($params);
        $products = $query->fetchAll();
        $ids = array_column($products, 'id');
        $variantsByProduct = [];
        if ($ids) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $variants = $this->db->prepare(
                'SELECT v.id, v.product_id, v.size, v.price, a.available_quantity AS stock_quantity
                FROM delish_product_variants v JOIN (' .
                    InventoryRepository::AVAILABILITY_SQL .
                    ') a ON a.variant_id=v.id WHERE ' .
                    implode(' AND ', $conditions) .
                    " AND v.product_id IN ($placeholders) ORDER BY v.price,v.id",
            );
            $variants->execute(array_merge($variantParams, $ids));
            foreach ($variants->fetchAll() as $variant) {
                $variantsByProduct[$variant['product_id']][] = $variant;
            }
        }
        foreach ($products as &$product) {
            $product['variants'] = $variantsByProduct[$product['id']] ?? [];
            $only = count($product['variants']) === 1 ? $product['variants'][0] : null;
            $product['single_size'] = $only['size'] ?? null;
            $product['single_variant_id'] = $only['id'] ?? null;
        }
        unset($product);
        return ['products' => $products, 'total' => $total, 'page' => $page];
    }

    // List the sizes or pack options offered by active products.
    public function sizes(): array
    {
        return $this->db
            ->query(
                'SELECT DISTINCT v.size FROM delish_product_variants v JOIN delish_products p ON p.id=v.product_id
            WHERE v.is_active=1 AND p.is_active=1 ORDER BY v.size',
            )
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    // Load one active product and its active pack options.
    public function product(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT p.*, c.name AS category_name FROM delish_products p JOIN delish_categories c ON c.id=p.category_id WHERE p.id=:id AND p.is_active=1',
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch();
        if (!$product) {
            return null;
        }
        $statement = $this->db->prepare(
            'SELECT v.id,v.sku,v.size,v.price,a.available_quantity AS stock_quantity FROM delish_product_variants v JOIN (' .
                InventoryRepository::AVAILABILITY_SQL .
                ') a ON a.variant_id=v.id WHERE v.product_id=:id AND v.is_active=1 ORDER BY v.price,v.id',
        );
        $statement->execute(['id' => $id]);
        $product['variants'] = $statement->fetchAll();
        return $product;
    }

    // Find the active product that replaced or now contains an older product or variant.
    public function groupedDestination(int $id, ?int $variant = null): ?array
    {
        $query = $this->db->prepare('SELECT target.id,target.name,target.storefront_details FROM delish_products source
            LEFT JOIN delish_product_variants v ON v.id=? AND v.is_active=1
            JOIN delish_products target ON target.id=COALESCE(v.product_id,source.merged_into_product_id)
            WHERE source.id=? AND source.is_active=0 AND source.merged_into_product_id IS NOT NULL
                AND target.is_active=1 AND target.category_id=source.category_id');
        $query->execute([$variant, $id]);
        return $query->fetch() ?: null;
    }

    // Find other active products in the same category.
    public function related(int $product, int $category): array
    {
        $statement = $this->db
            ->prepare('SELECT p.id, p.name, p.image_url, p.storefront_details, c.name AS category_name,
            (SELECT MIN(v.price) FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1) AS starting_price
            FROM delish_products p JOIN delish_categories c ON c.id=p.category_id
            WHERE p.is_active=1 AND p.id<>? AND EXISTS (
                SELECT 1 FROM delish_product_variants v WHERE v.product_id=p.id AND v.is_active=1)
            ORDER BY (p.category_id=?) DESC, p.name, p.id LIMIT 4');
        $statement->execute([$product, $category]);
        return $statement->fetchAll();
    }
}
