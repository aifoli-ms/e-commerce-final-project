<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the checkout review view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show the checked order details and total before the customer places the order.

use App\Core\{Session, View};
$checkoutStep = 2;
$summaryCart = $review['cart'];
$summaryFee = $review['fee'];
$isDelivery = $review['method'] === 'delivery';
$location = $review['location'] ?? '';
$addressLines = $isDelivery ? preg_split('/\R/u', trim($review['address'])) : [];
$addressLines = array_filter(
    $addressLines,
    static fn(string $line): bool => $line !== '' && ($location === '' || $line !== 'City/town: ' . $location),
);
?>
<script src="/assets/js/checkout.js" defer></script>
<div class="checkout-heading">
    <h1>Review your order</h1>
    <?php require dirname(__DIR__) . '/partials/checkout-progress.php'; ?>
</div>
<div class="checkout-layout">
    <section class="checkout-review-details" aria-labelledby="checkout-details-title">
        <div class="checkout-review-heading">
            <h2 id="checkout-details-title">Contact and fulfilment</h2>
            <a class="checkout-review-edit" href="/checkout?edit=<?= View::escape($key) ?>">Change details</a>
        </div>
        <div class="checkout-review-grid">
            <section class="checkout-review-panel" aria-labelledby="review-contact-title">
                <h3 id="review-contact-title">Contact information</h3>
                <p class="checkout-review-primary"><?= View::escape($review['name']) ?></p>
                <dl class="checkout-review-contact">
                    <div><dt>Email</dt><dd><?= View::escape($review['email']) ?></dd></div>
                    <div><dt>Phone</dt><dd><?= View::escape($review['phone']) ?></dd></div>
                </dl>
            </section>
            <section class="checkout-review-panel" aria-labelledby="review-fulfilment-title">
                <h3 id="review-fulfilment-title"><?= $isDelivery ? 'Delivery address' : 'Store pickup' ?></h3>
                <?php if ($isDelivery): ?>
                    <div class="checkout-review-destination">
                        <?php if ($location !== ''): ?><p class="checkout-review-primary"><?= View::escape(
    $location,
) ?></p><?php endif; ?>
                        <span class="checkout-review-zone"><?= View::escape($review['zone']['zone_name']) ?></span>
                    </div>
                    <?php if ($addressLines): ?>
                        <ul class="checkout-review-address">
                            <?php foreach ($addressLines as $line): ?>
                                <li><?= View::escape($line) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="description"><?= View::escape($review['pickup']) ?></p>
                <?php endif; ?>
                <?php if ($review['estimate']): ?>
                    <p class="checkout-review-estimate"><?= View::escape($review['estimate']) ?></p>
                <?php endif; ?>
            </section>
        </div>
        <div class="checkout-review-payment">
            <h3>Payment</h3>
            <?php if ($paymentChannels): ?>
                <p>You’ll choose <?= View::escape(
                    implode(
                        ' or ',
                        array_map(
                            static fn(string $channel): string => $channel === 'card' ? 'card' : 'Mobile Money',
                            $paymentChannels,
                        ),
                    ),
                ) ?> at Paystack checkout after saving this order.</p>
            <?php else: ?>
                <p>Online payments are currently unavailable. This will save your order as pending.</p>
            <?php endif; ?>
        </div>
    </section>
    <aside class="checkout-summary" aria-labelledby="order-summary-title">
        <?php require dirname(__DIR__) . '/partials/checkout-summary.php'; ?>
        <p class="muted checkout-summary-note">We’ll check stock again when you place your order.</p>
        <form action="/actions/checkout_action.php" method="post" data-checkout-final>
            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
            <input type="hidden" name="checkout_key" value="<?= View::escape($key) ?>">
            <button type="submit" class="checkout-next">Place order</button>
        </form>
        <a class="checkout-support-link" href="/contact">Get help with checkout</a>
    </aside>
</div>
