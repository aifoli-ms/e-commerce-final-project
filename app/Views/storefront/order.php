<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the order view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show an accessible order, its fulfilment details, payment status, and purchase-review links.

use App\Core\{Money, Session, View};

$localDate = static fn(string $date): string => (new DateTimeImmutable($date, new DateTimeZone('UTC')))
    ->setTimezone(new DateTimeZone('Africa/Accra'))
    ->format('j M Y, H:i');
$statusLabel = static fn(string $status): string => ucfirst(str_replace('_', ' ', $status));

$isPickup = $order['fulfilment_method'] === 'pickup';
$isPending = $order['status'] === 'pending';
$isException = $order['status'] === 'payment_exception';
$reference = View::escape($order['order_reference']);
$latestPayment = $payment_history ? end($payment_history) : null;
$recordedPayment = $latestPayment;
$needsReview = false;
$paymentBlocked = false;
foreach ($payment_history as $attempt) {
    if ($attempt['accepted_for_order']) {
        $recordedPayment = $attempt;
    }
    if ($attempt['reconciliation_reason'] !== null) {
        $needsReview = true;
    }
    if (in_array($attempt['status'], ['success', 'refunded'], true)) {
        $paymentBlocked = true;
    }
}
$paymentBlocked = $paymentBlocked || $needsReview;

$heading = match (true) {
    $isException => 'Payment needs attention',
    $payment_confirmed => 'Payment confirmed.',
    $isPending => 'Order saved. Awaiting payment.',
    default => 'Your order details.',
};

$timeline = [['Order placed', $order['created_at']]];
if ($order['paid_at']) {
    $timeline[] = [$order['inventory_deducted_at'] ? 'Payment verified' : 'Charge recorded', $order['paid_at']];
}
foreach ($transitions ?? [] as $change) {
    $timeline[] = [$statusLabel($change['status'] ?? 'updated'), $change['created_at']];
}
?>
<div class="order-page">
    <section class="order-banner" aria-labelledby="order-title">
        <div class="order-banner-intro">
            <?php if ($payment_confirmed): ?>
                <span class="order-confirmation-mark" aria-hidden="true"></span>
            <?php endif; ?>
            <div>
                <p class="eyebrow">Your Delish order</p>
                <h1 id="order-title"><?= View::escape($heading) ?></h1>
                <?php if ($payment_confirmed): ?>
                    <p>Thank you for shopping with Delish.</p>
                <?php elseif ($isPending): ?>
                    <p>Complete payment to confirm your order.</p>
                <?php endif; ?>
            </div>
        </div>
        <dl class="order-meta">
            <div class="order-reference">
                <dt>Order reference</dt>
                <dd><?= $reference ?></dd>
            </div>
            <div>
                <dt>Order status</dt>
                <dd><?= View::escape($statusLabel($order['status'])) ?></dd>
            </div>
            <div>
                <dt>Payment</dt>
                <dd>
                    <?= View::escape(
                        $payment_confirmed ? 'Verified' : $statusLabel($recordedPayment['status'] ?? 'unpaid'),
                    ) ?>
                    <?php if (!empty($recordedPayment['payment_method'])): ?>
                        <span>· <?= View::escape($statusLabel($recordedPayment['payment_method'])) ?></span>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>
    </section>

    <?php if ($isException): ?>
        <p class="order-warning">We recorded a charge but couldn’t fulfil the order. Do not pay again. Contact Delish support with your order reference.</p>
    <?php elseif ($needsReview): ?>
        <p class="order-warning">A payment record needs review. Do not pay again. Contact Delish support with your order reference.</p>
    <?php endif; ?>

    <?php if ($isPending): ?>
        <section class="order-card order-payment" aria-labelledby="order-payment-title">
            <h2 id="order-payment-title">Pay for your order</h2>
            <?php if (!$payment_ready): ?>
                <p>Online payment is currently unavailable. Contact Delish support for help with your order.</p>
            <?php elseif ($paymentBlocked): ?>
                <?php if (!$needsReview): ?>
                    <p class="order-warning">This payment requires manual review. Do not pay again.</p>
                <?php endif; ?>
            <?php elseif (
                $latestPayment &&
                $latestPayment['status'] === 'pending' &&
                $latestPayment['initialization_state'] !== 'ready'
            ): ?>
                <p>Check the status of your existing payment attempt before proceeding.</p>
            <?php elseif ($latestPayment && in_array($latestPayment['status'], ['failed', 'abandoned'], true)): ?>
                <p>Delish will check the previous attempt before opening a new payment.</p>
            <?php else: ?>
                <p>Paystack handles your payment on its secure checkout. Starting payment puts a temporary hold on your items.</p>
            <?php endif; ?>
            <?php if ($payment_ready): ?>
                <div class="order-actions">
                    <?php if (
                        !$paymentBlocked &&
                        (!$latestPayment ||
                            $latestPayment['status'] !== 'pending' ||
                            $latestPayment['initialization_state'] === 'ready')
                    ): ?>
                        <form action="/actions/payment_start_action.php" method="post">
                            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                            <input type="hidden" name="order_reference" value="<?= $reference ?>">
                            <?php if (
                                $latestPayment &&
                                in_array($latestPayment['status'], ['failed', 'abandoned'], true)
                            ): ?>
                                <button type="submit" name="retry" value="1">Retry payment</button>
                            <?php else: ?>
                                <button type="submit"><?= $latestPayment
                                    ? 'Continue existing payment'
                                    : 'Pay with Paystack' ?></button>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                    <?php if ($latestPayment): ?>
                        <form action="/actions/payment_check_action.php" method="post">
                            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                            <input type="hidden" name="order_reference" value="<?= $reference ?>">
                            <button type="submit" class="secondary">Check payment status</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="order-grid">
        <section class="order-card order-fulfilment" aria-labelledby="order-fulfilment-title">
            <h2 id="order-fulfilment-title"><?= $isPickup ? 'Store pickup' : 'Delivery details' ?></h2>
            <?php if (!empty($order['fulfilment_estimate'])): ?>
                <p class="order-estimate"><?= View::escape($order['fulfilment_estimate']) ?></p>
            <?php endif; ?>
            <?php if ($isPickup): ?>
                <p class="order-location"><?= View::escape($order['pickup_details'] ?? '') ?></p>
            <?php else: ?>
                <?php if (!empty($order['delivery_location_name']) || !empty($order['delivery_zone_name'])): ?>
                    <p class="order-location-label"><?= View::escape(
                        $order['delivery_location_name'] ?? '' ?: $order['delivery_zone_name'],
                    ) ?></p>
                <?php endif; ?>
                <p class="order-location"><?= View::escape($order['delivery_address'] ?? '') ?></p>
            <?php endif; ?>
            <div class="order-contact">
                <h3>Order contact</h3>
                <p>
                    <?= View::escape($order['customer_name']) ?><br>
                    <?= View::escape($order['customer_email']) ?><br>
                    <?= View::escape($order['customer_phone']) ?>
                </p>
            </div>
        </section>

        <section class="order-card order-receipt" aria-labelledby="order-summary-title">
            <h2 id="order-summary-title">Order summary</h2>
            <ul class="order-items" role="list">
                <?php foreach ($items as $item): ?>
                    <li>
                        <div class="order-thumbnail">
                            <?php
                            $image = $item['image_url'];
                            $imageName = $item['product_name'];
                            $imageSizes = '72px';
                            require dirname(__DIR__) . '/partials/image.php';
                            ?>
                        </div>
                        <div class="order-item-details">
                            <h3><?= View::escape($item['product_name']) ?></h3>
                            <p><?= View::escape($item['variant_size']) ?></p>
                            <p><?= (int) $item['quantity'] ?> × <?= Money::format($item['unit_price']) ?></p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <dl class="order-totals">
                <div><dt>Subtotal</dt><dd><?= Money::format($order['subtotal']) ?></dd></div>
                <div>
                    <dt><?= $isPickup ? 'Pickup' : 'Delivery' ?></dt>
                    <dd><?= $isPickup ? 'Free' : Money::format($order['delivery_fee']) ?></dd>
                </div>
                <div class="order-total">
                    <dt><?= $payment_confirmed ? 'Total paid' : 'Order total' ?></dt>
                    <dd><?= Money::format($order['total_amount']) ?></dd>
                </div>
            </dl>
        </section>

        <section class="order-card order-progress" aria-labelledby="order-progress-title">
            <h2 id="order-progress-title">Order timeline</h2>
            <ol class="order-timeline" role="list">
                <?php foreach ($timeline as [$label, $date]): ?>
                    <li>
                        <strong><?= View::escape($label) ?></strong>
                        <span><?= $localDate($date) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>

    <div class="order-actions order-footer-actions">
        <a class="button" href="/shop">Continue shopping</a>
        <a class="button secondary" href="/contact">Contact support</a>
        <?php if ($payment_confirmed && $order['user_id'] === null && Session::userId() === null): ?>
            <a class="order-account-link" href="/register">Create an account for future purchases</a>
        <?php endif; ?>
    </div>

    <?php if (
        $payment_confirmed &&
        $order['user_id'] !== null &&
        in_array(
            $order['status'],
            ['paid', 'processing', 'dispatched', 'delivered', 'ready_for_pickup', 'collected'],
            true,
        )
    ): ?>
        <section class="order-card order-reviews" aria-labelledby="purchase-review-title">
            <div class="order-review-heading">
                <div><p class="eyebrow">Made part of your day?</p><h2 id="purchase-review-title">Review your purchase</h2><p>Share your experience with the products in this order.</p></div>
                <span class="order-review-count"><?= count($items) ?> <?= count($items) === 1
     ? 'item'
     : 'items' ?></span>
            </div>
            <ul class="order-review-list" role="list">
                <?php foreach ($items as $item): ?>
                    <li class="order-review-item">
                        <div class="order-review-image">
                            <?php
                            $image = $item['image_url'];
                            $imageName = $item['product_name'];
                            $imageSizes = '72px';
                            require dirname(__DIR__) . '/partials/image.php';
                            ?>
                        </div>
                        <div class="order-review-details">
                            <h3><?= View::escape($item['product_name']) ?></h3>
                            <p><?= View::escape(
                                $item['variant_size'],
                            ) ?> <span aria-hidden="true">·</span> <?= (int) $item['quantity'] ?> <?= (int) $item[
     'quantity'
 ] === 1
     ? 'pack'
     : 'packs' ?></p>
                            <?php if (!empty($item['review_status'])): ?>
                                <span class="order-review-status"><?= View::escape(
                                    match ($item['review_status']) {
                                        'pending' => 'Review submitted · Awaiting moderation',
                                        'approved' => 'Your review is published',
                                        'rejected' => 'Review submitted · Not approved',
                                        default => 'Review submitted',
                                    },
                                ) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (empty($item['review_status'])): ?>
                            <a class="button secondary order-review-button" href="/review?item=<?= (int) $item[
                                'id'
                            ] ?>" aria-label="Write a review for <?= View::escape(
    $item['product_name'] . ', ' . $item['variant_size'],
) ?>">Write a review <span aria-hidden="true">↗</span></a>
                        <?php else: ?><span class="order-review-complete" aria-label="Review already submitted">Submitted <span aria-hidden="true">✓</span></span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
