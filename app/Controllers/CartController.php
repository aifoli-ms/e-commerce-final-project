<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this controller, focusing on positive(), hash(), lockUser(), and create()
 *   and consistent inline documentation.
 *
 * My contribution:
 * - I handled the other 70%, building on the semester lab patterns and
 *   tailoring data flow and validation for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Core\Money;

// Manage cart quantities, stock checks, totals, and guest-to-account cart merging.
final class CartController
{
    private \App\Models\CartRepository $carts;
    // Set up the cart model used for cart operations.
    public function __construct(private PDO $db)
    {
        $this->carts = new \App\Models\CartRepository($db);
    }

    // Require a positive whole-number input within the allowed maximum.
    public static function positive(mixed $value, int $maximum = 99): int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,17}$/D', $value) || (int) $value > $maximum) {
            throw new \InvalidArgumentException('Choose a valid item and quantity between 1 and 99.');
        }
        return (int) $value;
    }

    // Check the browser token format and hash it before database lookup.
    private static function hash(string $token): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new \InvalidArgumentException('Invalid cart token.');
        }
        return hash('sha256', $token);
    }

    // Lock the signed-in account before changing or merging its carts.
    private function lockUser(?int $user): void
    {
        if ($user === null) {
            return;
        }
        if (!$this->carts->lockUser($user)) {
            throw new \InvalidArgumentException('Please sign in again.');
        }
    }

    // Create a new guest or account cart using the token hash.
    private function create(string $hash, ?int $user): int
    {
        return $this->carts->create($hash, $user);
    }

    // Find or create the current cart while checking expiry and token ownership.
    private function current(string $token, ?int $user): int
    {
        $hash = self::hash($token);
        $this->lockUser($user);
        $cart = $this->carts->current($hash, $user);
        if ($cart) {
            // Start with an empty cart when the old one has expired.
            if (strtotime($cart['expires_at'] . ' UTC') <= time()) {
                $this->carts->clear((int) $cart['id']);
            }
            $this->carts->touch((int) $cart['id']);
            return (int) $cart['id'];
        }
        // A logged-out customer's old token cannot acquire their account cart.
        if ($this->carts->hashExists($hash)) {
            throw new \InvalidArgumentException('Your cart session has changed. Reload after signing out.');
        }
        return $this->create($hash, $user);
    }

    // Save related changes together, or undo them if any step fails.
    private function transaction(callable $operation): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $operation();
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    // Reject a cart whose total exceeds the supported amount.
    private function assertTotal(int $cart): void
    {
        $sum = 0;
        foreach ($this->carts->priceQuantities($cart) as $item) {
            $sum += Money::pesewas($item['price']) * (int) $item['quantity'];
        }
        if ($sum > 999999999999) {
            throw new \InvalidArgumentException('The cart exceeds the supported order total. Please remove items.');
        }
    }

    // Apply an item change after checking availability, stock, and quantity limits.
    public function change(string $token, ?int $user, int $variant, int $quantity, string $action): int
    {
        if ($variant < 1 || $quantity < 1 || $quantity > 99 || !in_array($action, ['add', 'set', 'remove'], true)) {
            throw new \InvalidArgumentException('Invalid cart change.');
        }
        return $this->transaction(function () use ($token, $user, $variant, $quantity, $action): int {
            $cart = $this->current($token, $user);
            if ($action === 'remove') {
                $this->carts->remove($cart, $variant);
                return $this->carts->itemCount($cart);
            }
            $stock = $this->carts->stock($variant);
            if ($stock === false) {
                throw new \InvalidArgumentException('This product is no longer available.');
            }
            $old = $this->carts->quantity($cart, $variant);
            if ($action === 'set' && $old === false) {
                throw new \InvalidArgumentException('That item is not in your cart.');
            }
            $desired = $quantity + ($action === 'add' ? (int) $old : 0);
            if ($desired > 99 || $desired > (int) $stock) {
                throw new \InvalidArgumentException(
                    'The requested quantity is unavailable. Choose fewer items (maximum 99).',
                );
            }
            if ($action === 'set' && $desired === (int) $old) {
                return $this->carts->itemCount($cart);
            }
            if ($old === false) {
                if ($this->carts->count($cart) >= 100) {
                    throw new \InvalidArgumentException('Your cart can contain up to 100 different sizes.');
                }
            }
            if ($action === 'add') {
                $this->carts->append($cart, $variant, $quantity, $desired);
            } else {
                $this->carts->replace($cart, $variant, $desired);
            }
            $this->assertTotal($cart);
            return $this->carts->itemCount($cart);
        });
    }

    // Load cart items and calculate each line total and the subtotal in pesewas.
    public function contents(string $token, ?int $user): array
    {
        return $this->transaction(function () use ($token, $user): array {
            $cart = $this->current($token, $user);
            $items = $this->carts->items($cart);
            $total = 0;
            foreach ($items as &$item) {
                $item['available'] =
                    (bool) $item['variant_active'] &&
                    (bool) $item['product_active'] &&
                    $item['stock_quantity'] >= $item['quantity'];
                $line = Money::pesewas($item['price']) * (int) $item['quantity'];
                $item['line_total'] = $line;
                $total += $line;
            }
            unset($item);
            return ['items' => $items, 'subtotal' => $total];
        });
    }

    // Remove all item quantities from the current cart in one transaction.
    public function clear(string $token, ?int $user): void
    {
        $this->transaction(function () use ($token, $user): void {
            $this->carts->clear($this->current($token, $user));
        });
    }

    // Lock the account first so two requests cannot merge its carts at the same time.
    public function merge(string $guestToken, int $user, string $newToken): bool
    {
        // A transaction makes the merge atomic: every cart change is committed together or rolled back.
        // Locking the account serialises requests that use the same account lock, preventing overlapping merges.
        return $this->transaction(function () use ($guestToken, $user, $newToken): bool {
            $this->lockUser($user);
            // Load the customer's saved carts and the guest cart matching the hashed browser token.
            // The model uses FOR UPDATE to lock these cart rows until the transaction finishes.
            $carts = $this->carts->mergeSources($user, self::hash($guestToken));
            // Use an associative array: each variant ID is a key and its combined quantity is the value.
            // For example, variant 107 with 2 saved items and 3 guest items becomes [107 => 5].
            $quantities = [];
            $adjusted = false;
            // Visit each source cart, but skip expired contents so signing in cannot restore an expired cart.
            foreach ($carts as $cart) {
                if (strtotime($cart['expires_at'] . ' UTC') <= time()) {
                    $adjusted = true;
                    continue;
                }
                // Visit every item in this unexpired cart and add its quantity to the matching variant total.
                foreach ($this->carts->sourceItems((int) $cart['id']) as $item) {
                    // Cast database IDs and quantities to integers so model arguments and arithmetic use whole numbers.
                    $id = (int) $item['variant_id'];
                    // The ?? operator starts an unseen variant at zero before adding its current quantity.
                    // Items with the same variant ID therefore accumulate under one key.
                    $quantities[$id] = ($quantities[$id] ?? 0) + (int) $item['quantity'];
                }
            }
            // Sort by variant ID so stock rows are locked in a consistent order, reducing deadlock risk.
            ksort($quantities, SORT_NUMERIC);
            // Rotate all cart tokens by replacing source carts atomically. Expired contents stay expired.
            $destination = $this->create(self::hash($newToken), $user);
            // Move quantity lots from unexpired carts into the replacement cart, then delete the old carts.
            // Lots preserve which quantities came from earlier additions for later payment reconciliation.
            foreach ($carts as $source) {
                if (strtotime($source['expires_at'] . ' UTC') > time()) {
                    $this->carts->transferLots((int) $source['id'], $destination);
                }
                $this->carts->delete((int) $source['id']);
            }
            $cart = $destination;
            $count = 0;
            // Visit each combined variant total; stock() locks the variant and subtracts active reservations.
            foreach ($quantities as $id => $quantity) {
                $stock = $this->carts->stock($id);
                // Keep at most the requested quantity, 99 units, and the stock available after reservations.
                // This prevents the merged cart from promising more units than are currently available.
                $allowed = min($quantity, 99, (int) $stock);
                // Remove unavailable items and enforce the limit of 100 different variants in one cart.
                if ($stock === false || $allowed <= 0 || $count >= 100) {
                    $this->carts->consolidate($cart, $id, 0);
                    $adjusted = true;
                    continue;
                }
                // Remember any reduction so the sign-in action can tell the customer their cart was adjusted.
                if ($allowed !== $quantity) {
                    $adjusted = true;
                }
                // Update both the item total and its quantity lots to the allowed quantity.
                $this->carts->consolidate($cart, $id, $allowed);
                ++$count;
            }
            $this->assertTotal($cart);
            return $adjusted;
        });
    }
}
