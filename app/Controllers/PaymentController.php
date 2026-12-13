<?php
/*
 * AI Contribution: 65%
 * Independent Contribution: 35%
 *
 * AI-assisted sections:
 * - AI helped design and write the complex payment state machine in start(),
 *   holdStock(), releaseStock(), result(), and verify(), along with transaction()
 *   retry handling for deadlocks and uncertain provider responses.
 * - AI also added plain-language inline comments explaining lock ordering, stock
 *   reservation deadlines, and paid-order reconciliation safeguards.
 *
 * My contribution:
 * - I handled the remaining 35% of the file, including reference format checks
 *   in validReference() and referenceMatchesMode(), Paystack mode wiring, and
 *   reviewing the payment flow against the Delish by Harness order lifecycle.
 */
declare(strict_types=1);

namespace App\Controllers;

use App\Services\{ProviderException, CartReconciliationService, PaymentGateway, PaystackClient};

use PDO;
use App\Core\{Money, RetryTransactionException};
use App\Models\{InventoryRepository, PaymentRepository};

// Manage payment attempts, stock holds, verified results, and paid-order reconciliation.
final class PaymentController
{
    private PaymentRepository $payments;
    private InventoryRepository $inventory;
    // Set up payment and inventory models with the provider and payment settings.
    public function __construct(private PDO $db, private PaymentGateway $gateway, private array $settings)
    {
        $this->payments = new PaymentRepository($db);
        $this->inventory = new InventoryRepository($db);
    }

    // Save related changes together, or undo them if any step fails.
    private function transaction(callable $call): mixed
    {
        for ($attempt = 0; ; ++$attempt) {
            $this->db->beginTransaction();
            try {
                $result = $call();
                $this->db->commit();
                return $result;
            } catch (\Throwable $error) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                $retry =
                    $error instanceof RetryTransactionException ||
                    ($error instanceof \PDOException && in_array($error->errorInfo[1] ?? 0, [1213, 1205], true));
                if (!$retry || $attempt >= 2) {
                    throw $error;
                }
                usleep(20000 * (1 + $attempt));
            }
        }
    }

    // Check that a transaction reference has the expected Delish payment format.
    public static function validReference(mixed $value): bool
    {
        return is_string($value) && (bool) preg_match('/^DHP-(?:LIVE-)?[A-F0-9]{40}$/D', $value);
    }

    // Return the configured payment mode, defaulting to test.
    private function mode(): string
    {
        return $this->settings['mode'] ?? 'test';
    }

    // Check that the payment reference belongs to the configured test or live mode.
    private function referenceMatchesMode(string $reference): bool
    {
        return self::validReference($reference) &&
            str_starts_with($reference, 'DHP-LIVE-') === ($this->mode() === 'live');
    }

    // Check order access, reserve stock, and prepare or reuse a hosted payment attempt.
    public function start(int $orderId, ?int $user, ?string $access, bool $retry = false): string
    {
        // Check Paystack before starting the database transaction so a slow reply can’t hold its locks.
        $history = $this->payments->forOrder($orderId);
        $latest = $history ? end($history) : null;
        if (
            $latest &&
            ($retry ||
                $latest['initialization_state'] === 'uncertain' ||
                ($latest['initialization_state'] === 'in_progress' &&
                    strtotime($latest['initialization_started_at'] . ' UTC') < time() - 30))
        ) {
            $order = $this->payments->order($orderId);
            if (!$order || !CheckoutController::canAccess($order, $user, $access)) {
                throw new \DomainException('Order unavailable.');
            }
            if (!$this->referenceMatchesMode($latest['transaction_reference'])) {
                throw new \InvalidArgumentException(
                    'This order has a payment in another mode. Contact support before paying.',
                );
            }
            if ($latest['initialization_state'] === 'in_progress') {
                $this->payments->uncertain((int) $latest['id']);
            }
            $checked = $this->verify($latest['transaction_reference']);
            if ($retry && !in_array($checked['state'], ['failed', 'abandoned'], true)) {
                throw new \InvalidArgumentException(
                    'The previous attempt is not currently confirmed failed or abandoned. Check its status; do not start another payment.',
                );
            }
        }
        $claim = $this->transaction(function () use ($orderId, $user, $access, $retry): array {
            $order = $this->payments->order($orderId, true);
            if (!$order || !CheckoutController::canAccess($order, $user, $access)) {
                throw new \DomainException('Order unavailable.');
            }
            if (
                $order['status'] !== 'pending' ||
                $order['paid_at'] !== null ||
                $order['inventory_deducted_at'] !== null
            ) {
                throw new \InvalidArgumentException(
                    'This order is no longer awaiting payment. Check its current status.',
                );
            }
            $history = $this->payments->forOrder($orderId, true);
            $latest = $history ? end($history) : null;
            foreach ($history as $payment) {
                if (
                    in_array($payment['status'], ['success', 'refunded'], true) ||
                    $payment['accepted_for_order'] ||
                    $payment['reconciliation_reason'] !== null
                ) {
                    throw new \InvalidArgumentException(
                        'A payment needs manual review. Do not make another payment for this order.',
                    );
                }
            }
            if ($latest && !$this->referenceMatchesMode($latest['transaction_reference'])) {
                throw new \InvalidArgumentException(
                    'This order has a payment in another mode. Contact support before paying.',
                );
            }
            if ($latest && $latest['status'] === 'pending') {
                if ($latest['initialization_state'] === 'ready' && $latest['authorization_url'] !== null) {
                    $deadline = $this->inventory->deadline((int) $latest['id']);
                    if ($deadline === null) {
                        $this->holdStock($orderId, (int) $latest['id']);
                    } elseif (strtotime($deadline . ' UTC') <= time()) {
                        throw new \InvalidArgumentException(
                            'The stock hold expired. Check payment status before continuing.',
                        );
                    }
                    return ['url' => PaystackClient::authorizationUrl($latest['authorization_url'])];
                }
                if (
                    $latest['initialization_state'] === 'in_progress' &&
                    strtotime($latest['initialization_started_at'] . ' UTC') < time() - 30
                ) {
                    $this->payments->uncertain((int) $latest['id']);
                }
                return ['wait' => true];
            }
            if (
                $latest &&
                (!$retry ||
                    !in_array($latest['status'], ['failed', 'abandoned'], true) ||
                    $latest['verified_at'] === null)
            ) {
                throw new \InvalidArgumentException('Check the previous payment status before retrying.');
            }
            if (count($history) >= 5) {
                throw new \InvalidArgumentException(
                    'The payment attempt limit has been reached. Contact the business for resolution.',
                );
            }
            $reference = ($this->mode() === 'live' ? 'DHP-LIVE-' : 'DHP-') . strtoupper(bin2hex(random_bytes(20)));
            $id = $this->payments->create($order, $reference);
            // Hold the stock before sending the customer to Paystack.
            $this->holdStock($orderId, $id);
            return ['id' => $id, 'reference' => $reference, 'order' => $order];
        });
        if (isset($claim['url'])) {
            return $claim['url'];
        }
        if (isset($claim['wait'])) {
            throw new ProviderException('uncertain');
        }
        try {
            $data = $this->gateway->initialize([
                'email' => $claim['order']['customer_email'],
                'amount' => (string) Money::pesewas($claim['order']['total_amount']),
                'currency' => 'GHS',
                'reference' => $claim['reference'],
                'callback_url' => $this->settings['callback_url'],
                'channels' => $this->settings['channels'],
            ]);
            if (($data['reference'] ?? null) !== $claim['reference']) {
                throw new ProviderException('invalid_reference');
            }
            $url = PaystackClient::authorizationUrl($data['authorization_url'] ?? null);
            $this->payments->initialized($claim['id'], $url);
            return $url;
        } catch (\Throwable $error) {
            $this->payments->uncertain($claim['id']);
            if ($error instanceof ProviderException) {
                throw $error;
            }
            throw new ProviderException('unavailable');
        }
    }

    // Check available inventory and reserve each ordered quantity for the payment.
    private function holdStock(int $order, int $payment): void
    {
        $items = $this->payments->items($order);
        if (!$items) {
            throw new \InvalidArgumentException('This order has no purchasable items.');
        }
        foreach ($items as $item) {
            $id = (int) $item['variant_id'];
            $variant = $this->payments->variant($id);
            if (
                !$variant ||
                !$variant['is_active'] ||
                !$variant['product_active'] ||
                (int) $variant['stock_quantity'] - $this->inventory->reserved($id) < (int) $item['quantity']
            ) {
                throw new \InvalidArgumentException(
                    'An item is unavailable. Do not pay for this order; return to your cart.',
                );
            }
        }
        foreach ($items as $item) {
            $this->inventory->hold(
                $payment,
                (int) $item['variant_id'],
                (int) $item['quantity'],
                $this->settings['reservation_minutes'] ?? 30,
            );
        }
    }

    // Lock the ordered variants and release the relevant stock reservations.
    private function releaseStock(int $order, ?int $payment = null, bool $expiredOnly = false): void
    {
        foreach ($this->payments->items($order) as $item) {
            $this->payments->variant((int) $item['variant_id']);
        }
        $this->inventory->release($order, $payment, $expiredOnly);
    }

    // Validate the provider result and convert it into the values used by the app.
    private function normalize(array $data): array
    {
        // Turn the provider response into a checked internal shape before changing local records.
        // Reject malformed fields rather than treating any API response as proof of payment.
        $status = $data['status'] ?? null;
        $amount = $data['amount'] ?? null;
        // Paystack amounts are in pesewas; accept a valid integer string and convert it to an integer.
        // The checks below reject other amount types and nonpositive amounts.
        if (is_string($amount) && preg_match('/^[1-9][0-9]{0,17}$/D', $amount)) {
            $amount = (int) $amount;
        }
        if (
            !is_string($status) ||
            !in_array(
                $status,
                ['success', 'failed', 'abandoned', 'pending', 'ongoing', 'processing', 'queued', 'reversed'],
                true,
            ) ||
            !is_int($amount) ||
            $amount <= 0 ||
            !is_string($data['reference'] ?? null) ||
            !is_string($data['domain'] ?? null) ||
            !is_string($data['currency'] ?? null) ||
            !preg_match('/^[A-Z]{3}$/D', $data['currency'])
        ) {
            throw new ProviderException('invalid_verification');
        }
        $channel = $data['channel'] ?? '';
        if ($channel === null) {
            $channel = '';
        }
        if (!is_string($channel) || ($channel !== '' && !preg_match('/^[a-z_]{1,40}$/D', $channel))) {
            throw new ProviderException('invalid_verification');
        }
        $paid = null;
        // A successful result must include a valid payment timestamp; convert it to UTC for storage.
        if ($status === 'success') {
            if (
                !is_string($data['paid_at'] ?? null) ||
                !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $data['paid_at'])
            ) {
                throw new ProviderException('invalid_verification');
            }
            try {
                $date = new \DateTimeImmutable($data['paid_at']);
                $errors = \DateTimeImmutable::getLastErrors();
                if ($errors && ($errors['warning_count'] || $errors['error_count'])) {
                    throw new \RuntimeException('Invalid date.');
                }
                $paid = $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } catch (\Exception) {
                throw new ProviderException('invalid_verification');
            }
        }
        return [
            'status' => $status,
            'amount' => $amount,
            'reference' => $data['reference'],
            'domain' => $data['domain'],
            'currency' => $data['currency'],
            'channel' => $channel,
            'paid_at' => $paid,
        ];
    }

    // Describe the verified payment state and the order it belongs to.
    private function result(array $payment, array $order): array
    {
        $state = $payment['status'];
        if ($state === 'success') {
            $state = $payment['accepted_for_order']
                ? ($payment['reconciliation_reason'] === null
                    ? 'accepted'
                    : 'exception')
                : ($payment['reconciliation_reason'] === 'duplicate_success'
                    ? 'duplicate'
                    : 'exception');
        }
        return [
            'state' => $state,
            'order_id' => (int) $order['id'],
            'order_reference' => $order['order_reference'],
        ];
    }

    // Check the provider result against the order and apply accepted payment changes once.
    public function verify(string $reference): array
    {
        if (!$this->referenceMatchesMode($reference)) {
            throw new \InvalidArgumentException('Payment reference is unavailable in this mode.');
        }
        $local = $this->payments->byReference($reference);
        if (!$local) {
            throw new \InvalidArgumentException('Unknown payment reference.');
        }
        // Use the transaction reference to ask the configured gateway (Paystack in normal use) for its result.
        // A browser redirect can be forged or revisited, so only server-side verification supplies payment evidence.
        // normalize() checks the response types, status, amount, channel, and timestamp before we use it.
        $verified = $this->normalize($this->gateway->verify($reference));
        // Verify with the provider before opening this transaction, keeping network delays outside database locks.
        // The transaction then commits or rolls back payment records, stock, order status, and cart changes together.
        return $this->transaction(function () use ($local, $reference, $verified): array {
            // Lock the order row with FOR UPDATE so concurrent verification requests cannot finalise it together.
            $order = $this->payments->order((int) $local['order_id'], true);
            if (!$order) {
                throw new \RuntimeException('Payment order missing.');
            }
            // Lock its payment attempts and identify both this attempt and any payment already accepted for the order.
            $history = $this->payments->forOrder((int) $order['id'], true);
            $payment = null;
            $accepted = null;
            foreach ($history as $row) {
                if ($row['id'] === $local['id']) {
                    $payment = $row;
                }
                if ($row['accepted_for_order']) {
                    $accepted = $row;
                }
            }
            if (!$payment) {
                throw new \RuntimeException('Payment record missing.');
            }
            // Require the exact reference and test/live mode; !== rejects differences in either value or type.
            if ($verified['reference'] !== $reference || $verified['domain'] !== $this->mode()) {
                if (!in_array($payment['status'], ['success', 'refunded'], true)) {
                    $this->payments->reason(
                        (int) $payment['id'],
                        $verified['reference'] !== $reference ? 'reference_mismatch' : 'mode_mismatch',
                    );
                }
                return [
                    'state' => 'unverified',
                    'order_id' => (int) $order['id'],
                    'order_reference' => $order['order_reference'],
                ];
            }
            // If an older failure arrives after a payment succeeds, keep the verified payment.
            // If this attempt was already processed, return its recorded result instead of deducting stock again.
            // A later provider reversal is flagged for review without replaying fulfilment.
            if (in_array($payment['status'], ['success', 'refunded'], true)) {
                if ($payment['status'] === 'success' && $verified['status'] === 'reversed') {
                    $this->payments->reason((int) $payment['id'], 'provider_reversed');
                    $payment['reconciliation_reason'] = 'provider_reversed';
                }
                return $this->result($payment, $order);
            }
            // A null reason means no acceptance problem has been found yet.
            // Otherwise, store a short reason code so the payment can be reviewed instead of fulfilled automatically.
            $reason = null;
            // Require exact currency values and types with !==; all records must use GHS.
            // Money::pesewas() turns GHS 55.00 into integer 5500 for an exact amount comparison.
            // This avoids floating-point rounding while also checking the stored order total.
            if ($verified['currency'] !== 'GHS' || $order['currency'] !== 'GHS' || $payment['currency'] !== 'GHS') {
                $reason = 'currency_mismatch';
            } elseif (
                $verified['amount'] !== Money::pesewas($payment['amount']) ||
                $payment['amount'] !== $order['total_amount']
            ) {
                $reason = 'amount_mismatch';
            }
            if ($verified['status'] !== 'success') {
                if ($reason !== null || $verified['status'] === 'reversed') {
                    $this->payments->reason((int) $payment['id'], $reason ?? 'provider_reversed');
                    return [
                        'state' => 'unverified',
                        'order_id' => (int) $order['id'],
                        'order_reference' => $order['order_reference'],
                    ];
                }
                if (in_array($verified['status'], ['failed', 'abandoned'], true)) {
                    $this->payments->observation(
                        (int) $payment['id'],
                        $verified['status'],
                        $verified['channel'],
                        null,
                        $verified['amount'],
                        $verified['currency'],
                        null,
                    );
                    $payment['status'] = $verified['status'];
                    $this->releaseStock((int) $order['id'], (int) $payment['id']);
                } else {
                    $this->payments->observation(
                        (int) $payment['id'],
                        'pending',
                        $verified['channel'],
                        null,
                        $verified['amount'],
                        $verified['currency'],
                        null,
                    );
                    $payment['status'] = 'pending';
                    $deadline = $this->inventory->deadline((int) $payment['id']);
                    if ($deadline !== null && strtotime($deadline . ' UTC') <= time()) {
                        $this->releaseStock((int) $order['id'], (int) $payment['id'], true);
                    }
                }
                return $this->result($payment, $order);
            }
            if ($reason === null && !in_array($verified['channel'], ['card', 'mobile_money'], true)) {
                $reason = 'unsupported_channel';
            }
            // A different payment may already have paid this order; flag another success instead of fulfilling twice.
            if ($reason === null && $accepted !== null) {
                $reason = 'duplicate_success';
            }
            if (
                $reason === null &&
                ($order['status'] !== 'pending' ||
                    $order['paid_at'] !== null ||
                    $order['inventory_deducted_at'] !== null)
            ) {
                $reason = 'order_not_pending';
            }
            // Check that the order can still be filled without using stock held for other customers.
            $reconciler = new CartReconciliationService($this->db);
            $physical = [];
            if ($reason === null) {
                $reconciler->lockTargets((int) $order['id']);
                $items = $this->payments->items((int) $order['id']);
                if (!$items) {
                    $reason = 'missing_order_items';
                }
                foreach ($items as $item) {
                    $variant = $this->payments->variant((int) $item['variant_id']);
                    $id = (int) $item['variant_id'];
                    if (
                        !$variant ||
                        !$variant['is_active'] ||
                        !$variant['product_active'] ||
                        (int) $variant['stock_quantity'] - $this->inventory->reserved($id, (int) $order['id']) <
                            (int) $item['quantity']
                    ) {
                        $reason = 'insufficient_stock';
                    } else {
                        $physical[$id] = (int) $variant['stock_quantity'];
                    }
                }
            }
            // Record the verified provider success and any reason that prevents automatic acceptance.
            $this->payments->observation(
                (int) $payment['id'],
                'success',
                $verified['channel'],
                $verified['paid_at'],
                $verified['amount'],
                $verified['currency'],
                $reason,
            );
            // A provider success with a local mismatch needs manual review; release holds and mark an exception.
            // This branch deliberately skips stock deduction and cart reconciliation.
            if ($reason !== null) {
                $this->releaseStock((int) $order['id']);
                $this->payments->exception((int) $order['id'], $verified['paid_at']);
                return [
                    'state' => $reason === 'duplicate_success' ? 'duplicate' : 'exception',
                    'order_id' => (int) $order['id'],
                    'order_reference' => $order['order_reference'],
                ];
            }
            // With every acceptance check passed, release holds and deduct each purchased quantity once.
            // These writes remain inside the same transaction as the payment and order updates below.
            $this->inventory->release((int) $order['id']);
            foreach ($items as $item) {
                $id = (int) $item['variant_id'];
                $quantity = (int) $item['quantity'];
                $this->payments->deduct($id, $quantity);
                $this->inventory->movement(
                    $id,
                    (int) $order['id'],
                    null,
                    'sale',
                    $physical[$id],
                    $physical[$id] - $quantity,
                    'Verified payment',
                );
            }
            // Accept this payment, mark the order paid, and remove only its purchased cart quantities.
            // If cart reconciliation fails, throwing an exception rolls back these updates and the stock deductions.
            $this->payments->accept((int) $payment['id']);
            $this->payments->paid((int) $order['id'], $verified['paid_at']);
            if (!$reconciler->apply((int) $order['id'])) {
                throw new \RuntimeException('Paid cart reconciliation failed.');
            }
            return [
                'state' => 'accepted',
                'order_id' => (int) $order['id'],
                'order_reference' => $order['order_reference'],
            ];
        });
    }
}
