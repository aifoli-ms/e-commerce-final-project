<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with parameter binding, query helpers, and methods such as
 *   query(), lockUser(), create(), and current(), as well as inline comments.
 *
 * My contribution:
 * - I wrote the remaining 70% based on the semester lab database models,
 *   adapting the SQL queries and table columns for the Delish schema.
 */
declare(strict_types=1);

namespace App\Models;

use PDO;

// Read and update carts, cart quantities, and the lots used during checkout.
final class CartRepository
{
    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}
    // Prepare and run a database query with its values passed separately.
    private function query(string $sql, array $values = []): \PDOStatement
    {
        $query = $this->db->prepare($sql);
        $query->execute($values);
        return $query;
    }

    // Lock the customer account before changing or merging its carts.
    public function lockUser(int $user): bool
    {
        return (bool) $this->query('SELECT id FROM delish_users WHERE id=? FOR UPDATE', [$user])->fetch();
    }

    // Create a cart with a hashed browser token and optional customer account.
    public function create(string $hash, ?int $user): int
    {
        $this->query(
            'INSERT INTO delish_carts(user_id,session_token_hash,expires_at) VALUES (?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))',
            [$user, $hash],
        );
        return (int) $this->db->lastInsertId();
    }

    // Find the guest or account cart and lock it before changes.
    public function current(string $hash, ?int $user): ?array
    {
        return ($user === null
            ? $this->query(
                'SELECT id,expires_at FROM delish_carts WHERE session_token_hash=? AND user_id IS NULL FOR UPDATE',
                [$hash],
            )
            : $this->query('SELECT id,expires_at FROM delish_carts WHERE user_id=? ORDER BY id LIMIT 1 FOR UPDATE', [
                $user,
            ])
        )->fetch() ?:
            null;
    }

    // Check whether a cart already uses the supplied token hash.
    public function hashExists(string $hash): bool
    {
        return (bool) $this->query('SELECT id FROM delish_carts WHERE session_token_hash=?', [$hash])->fetch();
    }

    // Remove both item quantities and quantity lots from the cart.
    public function clear(int $cart): void
    {
        $this->query('DELETE FROM delish_cart_quantity_lots WHERE cart_id=?', [$cart]);
        $this->query('DELETE FROM delish_cart_items WHERE cart_id=?', [$cart]);
    }

    // Extend the cart expiry for another 30 days.
    public function touch(int $cart): void
    {
        $this->query('UPDATE delish_carts SET expires_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY) WHERE id=?', [
            $cart,
        ]);
    }

    // Remove one variant and its quantity lots from the cart.
    public function remove(int $cart, int $variant): void
    {
        $this->query('DELETE FROM delish_cart_quantity_lots WHERE cart_id=? AND variant_id=?', [$cart, $variant]);
        $this->query('DELETE FROM delish_cart_items WHERE cart_id=? AND variant_id=?', [$cart, $variant]);
    }

    // Read physical stock and subtract quantities held for other payment attempts.
    public function stock(int $variant): int|false
    {
        $stock = $this->query(
            'SELECT v.stock_quantity FROM delish_product_variants v JOIN delish_products p ON p.id=v.product_id WHERE v.id=? AND v.is_active=1 AND p.is_active=1 FOR UPDATE',
            [$variant],
        )->fetchColumn();
        return $stock === false
            ? false
            : max(0, (int) $stock - (new InventoryRepository($this->db))->reserved($variant));
    }

    // Read the quantity of one variant currently in the cart.
    public function quantity(int $cart, int $variant): int|false
    {
        $quantity = $this->query('SELECT quantity FROM delish_cart_items WHERE cart_id=? AND variant_id=?', [
            $cart,
            $variant,
        ])->fetchColumn();
        return $quantity === false ? false : (int) $quantity;
    }

    // Count the different variants in the cart.
    public function count(int $cart): int
    {
        return (int) $this->query('SELECT COUNT(*) FROM delish_cart_items WHERE cart_id=?', [$cart])->fetchColumn();
    }

    // Add up the quantities of all items in the cart.
    public function itemCount(int $cart): int
    {
        return (int) $this->query('SELECT COALESCE(SUM(quantity),0) FROM delish_cart_items WHERE cart_id=?', [
            $cart,
        ])->fetchColumn();
    }

    // Insert or update the total quantity recorded for one cart item.
    private function write(int $cart, int $variant, int $quantity): void
    {
        $this->query(
            'INSERT INTO delish_cart_items(cart_id,variant_id,quantity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE quantity=?',
            [$cart, $variant, $quantity, $quantity],
        );
    }

    // Increase an item quantity and record a new lot at its current price.
    public function append(int $cart, int $variant, int $quantity, int $total): void
    {
        $this->query(
            'INSERT INTO delish_cart_quantity_lots(cart_id,variant_id,quantity,unit_price_when_added)
            SELECT ?,id,?,price FROM delish_product_variants WHERE id=?',
            [$cart, $quantity, $variant],
        );
        $this->write($cart, $variant, $total);
    }

    // Replace an item quantity and rebuild its quantity lots.
    public function replace(int $cart, int $variant, int $quantity): void
    {
        $this->remove($cart, $variant);
        $this->append($cart, $variant, $quantity, $quantity);
    }

    // Move quantity lots from one cart to another.
    public function transferLots(int $source, int $destination): void
    {
        $this->query('UPDATE delish_cart_quantity_lots SET cart_id=? WHERE cart_id=?', [$destination, $source]);
    }

    // Load the cart quantity lots in the order they were added.
    public function lots(int $cart): array
    {
        return $this->query(
            'SELECT id,variant_id,quantity FROM delish_cart_quantity_lots WHERE cart_id=? ORDER BY id FOR UPDATE',
            [$cart],
        )->fetchAll();
    }

    // Keep only the allowed quantity across an item's lots and update its cart total.
    public function consolidate(int $cart, int $variant, int $allowed): void
    {
        // Preserve oldest lot IDs when stock limits trim a merged cart.
        $lots = $this->query(
            'SELECT id,quantity FROM delish_cart_quantity_lots WHERE cart_id=? AND variant_id=? ORDER BY id FOR UPDATE',
            [$cart, $variant],
        )->fetchAll();
        $remaining = $allowed;
        foreach ($lots as $lot) {
            $keep = min($remaining, (int) $lot['quantity']);
            $remaining -= $keep;
            if ($keep === 0) {
                $this->query('DELETE FROM delish_cart_quantity_lots WHERE id=?', [$lot['id']]);
            } elseif ($keep !== (int) $lot['quantity']) {
                $this->query('UPDATE delish_cart_quantity_lots SET quantity=? WHERE id=?', [$keep, $lot['id']]);
            }
        }
        if ($remaining !== 0) {
            throw new \RuntimeException('Cart quantity invariant failed.');
        }
        if ($allowed === 0) {
            $this->query('DELETE FROM delish_cart_items WHERE cart_id=? AND variant_id=?', [$cart, $variant]);
        } else {
            $this->write($cart, $variant, $allowed);
        }
    }

    // Load and lock the current product and variant details.
    public function variantDetails(int $variant): ?array
    {
        $row =
            $this->query(
                'SELECT v.id,v.sku,v.size,v.price,v.stock_quantity,v.is_active AS variant_active,p.is_active AS product_active,p.name FROM delish_product_variants v JOIN delish_products p ON p.id=v.product_id WHERE v.id=? FOR UPDATE',
                [$variant],
            )->fetch() ?:
            null;
        if ($row) {
            $row['stock_quantity'] = max(
                0,
                (int) $row['stock_quantity'] - (new InventoryRepository($this->db))->reserved($variant),
            );
        }
        return $row;
    }

    // Load current prices and quantities for checking the cart total.
    public function priceQuantities(int $cart): array
    {
        return $this->query(
            'SELECT v.price,i.quantity FROM delish_cart_items i JOIN delish_product_variants v ON v.id=i.variant_id WHERE i.cart_id=?',
            [$cart],
        )->fetchAll();
    }

    // Load cart items with their prices, availability, and price-change information.
    public function items(int $cart): array
    {
        return $this->query(
            'SELECT v.id AS variant_id,v.size,v.price,a.available_quantity AS stock_quantity,v.is_active AS variant_active,
            p.id AS product_id,p.is_active AS product_active,p.name,p.image_url,i.quantity,
            EXISTS (SELECT 1 FROM delish_cart_quantity_lots l WHERE l.cart_id=i.cart_id AND l.variant_id=i.variant_id
                 AND l.unit_price_when_added<>v.price) AS price_changed
            FROM delish_cart_items i JOIN delish_product_variants v ON v.id=i.variant_id
            JOIN delish_products p ON p.id=v.product_id JOIN (' .
                InventoryRepository::AVAILABILITY_SQL .
                ') a ON a.variant_id=v.id WHERE i.cart_id=? ORDER BY v.id',
            [$cart],
        )->fetchAll();
    }

    // Find and lock the account cart and the matching guest cart for merging.
    public function mergeSources(int $user, string $guestHash): array
    {
        return $this->query(
            'SELECT id,expires_at FROM delish_carts WHERE user_id=? OR (session_token_hash=? AND user_id IS NULL) ORDER BY id FOR UPDATE',
            [$user, $guestHash],
        )->fetchAll();
    }

    // Load the quantities that need to be merged from one cart.
    public function sourceItems(int $cart): array
    {
        return $this->query('SELECT variant_id,quantity FROM delish_cart_items WHERE cart_id=? ORDER BY variant_id', [
            $cart,
        ])->fetchAll();
    }

    // Delete the cart record after its contents have been handled.
    public function delete(int $cart): void
    {
        $this->query('DELETE FROM delish_carts WHERE id=?', [$cart]);
    }
}
