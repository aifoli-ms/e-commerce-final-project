<?php
/*
 * AI Contribution: 65%
 * Independent Contribution: 35%
 *
 * AI-assisted sections:
 * - AI primarily wrote the transactional checkout pipeline in cart(), quote(),
 *   prepare(), review(), and create(), including lot-invariant verification,
 *   server-side price fingerprinting, and stock rechecks inside transaction().
 * - AI also documented the locking order and guest vs. customer order access rules.
 *
 * My contribution:
 * - I contributed the remaining 35%, adapting the semester lab checkout structure,
 *   defining pickup/national delivery estimates, canAccess() ownership checks,
 *   and validating how Delish by Harness snapshots ordered items.
 */
declare(strict_types=1);

namespace App\Controllers;

use App\Services\{CheckoutInput};

use PDO;
use App\Core\Money;
use App\Models\{CartRepository, OrderRepository};

// Prepare checkout quotes and create orders using current prices and validated details.
final class CheckoutController
{
    public const PICKUP_ESTIMATE = 'Ready in 1 working day';
    public const NATIONAL_ESTIMATE = 'Delivery in 2–3 working days';

    private CartRepository $carts;
    private OrderRepository $orders;
    // Set up cart and order models and validate the configured pickup instructions.
    public function __construct(private PDO $db, private string $pickupDetails = '')
    {
        $this->carts = new CartRepository($db);
        $this->orders = new OrderRepository($db);
        if (strlen($pickupDetails) > 2000 || !preg_match('//u', $pickupDetails)) {
            throw new \RuntimeException('Invalid pickup configuration.');
        }
    }

    // Save related changes together, or undo them if any step fails.
    private function transaction(callable $call): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $call();
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    // Load the current cart and check its quantities, availability, and price limits.
    private function cart(string $token, ?int $user): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new \InvalidArgumentException('Your cart session expired. Return to your cart.');
        }
        if ($user !== null && !$this->carts->lockUser($user)) {
            throw new \InvalidArgumentException('Please sign in again.');
        }
        $cart = $this->carts->current(hash('sha256', $token), $user);
        if (!$cart || strtotime($cart['expires_at'] . ' UTC') <= time()) {
            throw new \InvalidArgumentException('Your cart has expired. Return to your cart.');
        }
        $id = (int) $cart['id'];
        $items = $this->carts->items($id);
        if (!$items || count($items) > 100) {
            throw new \InvalidArgumentException('Add products to your cart before checking out.');
        }
        $subtotal = 0;
        $snapshots = [];
        // Lock the cart first, then lock the variants in the same order each time.
        foreach ($items as $line) {
            $variant = $this->carts->variantDetails((int) $line['variant_id']);
            $quantity = (int) $line['quantity'];
            if (
                !$variant ||
                !$variant['variant_active'] ||
                !$variant['product_active'] ||
                $quantity < 1 ||
                $quantity > 99 ||
                $variant['stock_quantity'] < $quantity
            ) {
                throw new \InvalidArgumentException(
                    'A product or quantity is no longer available. Please update your cart.',
                );
            }
            $subtotal += Money::pesewas($variant['price']) * $quantity;
            $snapshots[] = [
                'variant_id' => (int) $variant['id'],
                'sku' => $variant['sku'],
                'name' => $variant['name'],
                'size' => $variant['size'],
                'price' => $variant['price'],
                'quantity' => $quantity,
                'image_url' => $line['image_url'],
            ];
        }
        if ($subtotal > 999999999999) {
            throw new \InvalidArgumentException('This cart exceeds the supported order total.');
        }
        $lots = $this->carts->lots($id);
        $totals = [];
        foreach ($lots as $lot) {
            $variant = (int) $lot['variant_id'];
            $totals[$variant] = ($totals[$variant] ?? 0) + (int) $lot['quantity'];
        }
        foreach ($snapshots as $item) {
            if (($totals[$item['variant_id']] ?? 0) !== $item['quantity']) {
                throw new \RuntimeException('Cart lot invariant failed.');
            }
            unset($totals[$item['variant_id']]);
        }
        if ($totals) {
            throw new \RuntimeException('Cart lot invariant failed.');
        }
        return ['cart_id' => $id, 'items' => $snapshots, 'lots' => $lots, 'subtotal' => $subtotal];
    }

    // Create a fingerprint used to detect changes to cart items or prices.
    private function fingerprint(array $cart): string
    {
        return hash('sha256', json_encode($cart, JSON_THROW_ON_ERROR));
    }

    // Build a checkout quote containing the cart and current fulfilment options.
    public function quote(string $token, ?int $user): array
    {
        return $this->transaction(function () use ($token, $user): array {
            $cart = $this->cart($token, $user);
            return [
                'key' => bin2hex(random_bytes(32)),
                'created_at' => time(),
                'user' => $user,
                'cart_hash' => hash('sha256', $token),
                'fingerprint' => $this->fingerprint($cart),
                'cart' => $cart,
                'zones' => $this->orders->zones(),
                'locations' => $this->orders->locations(),
                'location_selection' => true,
                'pickup_details' => trim($this->pickupDetails),
            ];
        });
    }

    // Check that the quote still belongs to this customer and cart and has not expired.
    private function context(string $token, ?int $user, array $quote): void
    {
        if (
            ($quote['user'] ?? null) !== $user ||
            !hash_equals($quote['cart_hash'] ?? '', hash('sha256', $token)) ||
            !isset($quote['created_at']) ||
            time() - $quote['created_at'] > 900
        ) {
            throw new \InvalidArgumentException(
                'Your checkout expired or account changed. Please start checkout again.',
            );
        }
    }

    // Require a nonempty text value within the field's length limit.
    private function text(mixed $value, int $maximum, string $message): string
    {
        if (
            !is_string($value) ||
            trim($value) === '' ||
            strlen(trim($value)) > $maximum ||
            !preg_match('//u', $value) ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)
        ) {
            throw new \InvalidArgumentException($message);
        }
        return trim($value);
    }

    // Validate checkout details, check the quote, and calculate the delivery fee and total.
    private function prepare(string $token, ?int $user, array $input, array $quote): array
    {
        $validated = CheckoutInput::validate($input);
        if ($validated['errors']) {
            throw new \InvalidArgumentException(reset($validated['errors']));
        }
        $input = $validated['values'];
        $this->context($token, $user, $quote);
        $cart = $this->cart($token, $user);
        if (!hash_equals($quote['fingerprint'], $this->fingerprint($cart))) {
            throw new \InvalidArgumentException(
                'Your cart or product prices changed. Return to checkout to review the new details.',
            );
        }
        $name = $this->text($input['name'] ?? null, 200, 'Enter your full name (up to 200 bytes).');
        $email = AccountController::email($input['email'] ?? null);
        $phone = $this->text($input['phone'] ?? null, 32, 'Enter a valid contact phone number.');
        $phone = preg_replace('/[ ()-]/', '', $phone);
        if (!preg_match('/^\+?[0-9]{7,15}$/D', $phone)) {
            throw new \InvalidArgumentException('Enter a valid contact phone number (7–15 digits).');
        }
        $method = $input['method'] ?? null;
        $zone = null;
        $fee = 0;
        $address = null;
        $pickup = null;
        $location = null;
        $estimate = null;
        // The server crosschecks the delivery fee before it saves the order.
        if ($method === 'delivery') {
            $zoneChoice = $input['zone'] ?? '';
            $special = str_starts_with($zoneChoice, 'location-');
            $zoneSelection = $quote['zone_selection'] ?? false;
            $locationSelection = !empty($quote['location_selection']) && !empty($quote['locations']);
            if ($locationSelection || $special || (!$zoneSelection && $quote['locations'])) {
                $id = CartController::positive(
                    $special ? substr($zoneChoice, 9) : $input['location'] ?? null,
                    999999999999999999,
                );
                $location = $this->orders->locations($id, overridesOnly: $zoneSelection);
                $quoted = array_column($quote['locations'], null, 'id')[$id] ?? null;
                $available = array_column($this->orders->locations(), null, 'id');
                if (!$location || !$quoted || $location !== $quoted || !isset($available[$id])) {
                    throw new \InvalidArgumentException(
                        'Delivery details changed. Start checkout again to see available locations and fees.',
                    );
                }
                if ($locationSelection && $zoneChoice !== (string) $location['zone_id']) {
                    throw new \InvalidArgumentException('Choose a city or town in your selected delivery zone.');
                }
                $zone = [
                    'id' => $location['zone_id'],
                    'zone_name' => $location['zone_name'],
                    'delivery_fee' => $location['delivery_fee'],
                ];
                $estimate = $location['estimate_days_max'] === null ? null : self::NATIONAL_ESTIMATE;
            } else {
                $zoneId = CartController::positive($zoneChoice, 999999999999999999);
                $zone = $this->orders->zone($zoneId);
                $quoted = array_column($quote['zones'], null, 'id')[$zoneId] ?? null;
                if (
                    !$zone ||
                    !$quoted ||
                    $quoted['delivery_fee'] !== $zone['delivery_fee'] ||
                    $quoted['zone_name'] !== $zone['zone_name'] ||
                    $quoted['zone_number'] !== $zone['zone_number']
                ) {
                    throw new \InvalidArgumentException(
                        'Delivery details changed. Start checkout again to see the current fee.',
                    );
                }
            }
            $fee = Money::pesewas($zone['delivery_fee']);
            $address = $this->text(
                $locationSelection
                    ? 'City/town: ' . $location['name'] . "\n" . $input['address']
                    : $input['address'] ?? null,
                2000,
                'Enter a delivery address (up to 2000 bytes).',
            );
        } elseif ($method === 'pickup') {
            $pickup = trim($this->pickupDetails);
            if ($pickup === '' || $pickup !== $quote['pickup_details']) {
                throw new \InvalidArgumentException(
                    'Pickup is unavailable or its details changed. Please restart checkout.',
                );
            }
            $estimate = self::PICKUP_ESTIMATE;
            // Save the pickup details with a zero delivery fee and no delivery address.
        } else {
            throw new \InvalidArgumentException('Choose delivery or pickup.');
        }
        $total = $cart['subtotal'] + $fee;
        if ($total <= 0 || $total > 999999999999) {
            throw new \InvalidArgumentException('This order total is unsupported. Please update your cart.');
        }
        return [
            'cart' => $cart,
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'method' => $method,
            'zone' => $zone,
            'address' => $address,
            'pickup' => $pickup,
            'location' => $location['name'] ?? null,
            'estimate' => $estimate,
            'fee' => $fee,
            'total' => $total,
        ];
    }

    // Prepare and check the order details inside a transaction before displaying them.
    public function review(string $token, ?int $user, array $input, array $quote): array
    {
        return $this->transaction(fn() => $this->prepare($token, $user, $input, $quote));
    }

    // Check the purchasing account or compare the guest access-token hash.
    public static function canAccess(array $order, ?int $user, ?string $access): bool
    {
        // For registered purchases, match the signed-in ID; for guest purchases, compare access-token hashes.
        // hash_equals() compares the hashes in constant time to avoid leaking matching prefixes through timing.
        return ($user !== null && $order['user_id'] !== null && (int) $order['user_id'] === $user) ||
            ($order['user_id'] === null &&
                $access !== null &&
                is_string($order['guest_access_hash']) &&
                hash_equals($order['guest_access_hash'], hash('sha256', $access)));
    }

    // Create the order and item snapshots, or return the order already created for this checkout key.
    public function create(string $token, ?int $user, array $input, array $quote, string $access): array
    {
        // The quote contains a random key created for this checkout attempt, not for each button click.
        // Reusing that key lets repeated submissions identify the same order.
        if (!preg_match('/^[a-f0-9]{64}$/D', $quote['key'] ?? '') || !preg_match('/^[a-f0-9]{64}$/D', $access)) {
            throw new \InvalidArgumentException('Invalid checkout request.');
        }
        $this->context($token, $user, $quote);
        // SHA-256 produces a stable lookup hash, so the database stores a fingerprint rather than the raw key.
        // Hashing is one-way; authorisation is still checked separately below.
        $key = hash('sha256', $quote['key']);
        // Look for an order already saved with this checkout-key hash before attempting another insert.
        $existing = $this->orders->byKey($key);
        if ($existing) {
            // canAccess() requires the purchasing account ID or, for a guest order, the matching access token.
            // Throwing an exception stops an unauthorised caller from receiving an existing order.
            if (!self::canAccess($existing, $user, $access)) {
                throw new \InvalidArgumentException('Checkout is unavailable.');
            }
            // For a valid checkout, returning the same order makes retries idempotent: repeated submissions
            // reuse one order instead of creating another.
            return $existing;
        }
        try {
            // Save the order, item snapshots, and cart allocations together, rolling everything back on failure.
            // Concurrent duplicate prevention also requires a UNIQUE database constraint on checkout_key_hash;
            // a transaction alone does not guarantee that two requests cannot insert the same key.
            return $this->transaction(function () use ($token, $user, $input, $quote, $access, $key): array {
                $review = $this->prepare($token, $user, $input, $quote);
                $reference = 'DH-' . strtoupper(bin2hex(random_bytes(12)));
                $order = $this->orders->create([
                    'user_id' => $user,
                    'order_reference' => $reference,
                    'customer_name' => $review['name'],
                    'customer_email' => $review['email'],
                    'customer_phone' => $review['phone'],
                    'fulfilment_method' => $review['method'],
                    'delivery_zone_id' => $review['zone']['id'] ?? null,
                    'delivery_address' => $review['address'],
                    'subtotal' => Money::decimal($review['cart']['subtotal']),
                    'delivery_fee' => Money::decimal($review['fee']),
                    'total_amount' => Money::decimal($review['total']),
                    // Store the same key hash on the new order so later retries can find it with byKey().
                    'checkout_key_hash' => $key,
                    'guest_access_hash' => hash('sha256', $access),
                    'delivery_zone_name' => $review['zone']['zone_name'] ?? null,
                    'pickup_details' => $review['pickup'],
                    'delivery_location_name' => $review['location'],
                    'fulfilment_estimate' => $review['estimate'],
                ]);
                foreach ($review['cart']['items'] as $item) {
                    $this->orders->addItem($order, $item);
                }
                foreach ($review['cart']['lots'] as $lot) {
                    $this->orders->allocate($order, $lot);
                }
                return $this->orders->byReference($reference);
            });
        } catch (\PDOException $error) {
            // If the same checkout is submitted twice, return the order that was already saved.
            // MySQL error 1062 means a unique value was duplicated; the transaction helper has already rolled back.
            // If another request saved this checkout first, find its order and check access again before returning it.
            if (($error->errorInfo[1] ?? 0) === 1062) {
                $existing = $this->orders->byKey($key);
                if ($existing && self::canAccess($existing, $user, $access)) {
                    return $existing;
                }
            }
            throw $error;
        }
    }
}
