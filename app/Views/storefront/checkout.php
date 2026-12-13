<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the checkout view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Collect contact and delivery or pickup details for the current cart.
 use App\Core\{Money,Session,View};
use App\Controllers\CheckoutController;
$checkoutStep = 1;
$summaryCart = $quote['cart'];
$summaryFee = null;
$hasLocations = !empty($quote['location_selection']) && !empty($quote['locations']);
$locationsByZone = [];
foreach ($hasLocations ? $quote['locations'] : [] as $location) {
    $locationsByZone[$location['zone_id']][] = $location;
}
if ($values['method'] === 'pickup' && $quote['pickup_details'] !== '') { $summaryFee = 0; }
if ($values['method'] === 'delivery') {
    foreach ($hasLocations ? ($locationsByZone[$values['zone']] ?? []) : $quote['zones'] as $option) {
        if ((string) $option['id'] === $values[$hasLocations ? 'location' : 'zone']) {
            $summaryFee = Money::pesewas($option['delivery_fee']);
        }
    }
}
?>
<script src="/assets/js/checkout.js" defer></script>
<div class="checkout-heading">
    <h1>Checkout</h1>
    <?php require dirname(__DIR__) . '/partials/checkout-progress.php'; ?>
</div>
<?php if ($errors): ?>
    <div class="form-error" id="checkout-errors" role="alert" tabindex="-1">
        <h2>Check your details</h2>
        <ul>
            <?php foreach ($errors as $errorField => $message): ?>
                <li><?php if (in_array($errorField, ['_form','name'], true)): ?><?= View::escape($message) ?>
                    <?php else: ?><a href="#<?= View::escape($errorField) ?>"><?= View::escape($message) ?></a><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<div class="checkout-layout checkout-details-layout">
    <form id="checkout-details-form" action="/actions/checkout_review_action.php" method="post" class="checkout-form" data-subtotal="<?= $quote['cart']['subtotal'] ?>">
        <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
        <input type="hidden" name="checkout_key" value="<?= View::escape($quote['key']) ?>">
        <section aria-labelledby="contact-title">
            <h2 id="contact-title">Contact information</h2>
            <?php if (Session::userId() === null): ?>
                <p>Continue as a guest or <a href="/login?next=%2Fcheckout">sign in</a> to use your saved details.</p>
            <?php endif; ?>
            <p class="muted checkout-required">Required fields are marked <span aria-hidden="true">*</span>.</p>
            <div class="checkout-field-grid">
                <?php
                $contactFields = [
                    ['first_name', 'First name', 'text', 'given-name', 99],
                    ['last_name', 'Last name', 'text', 'family-name', 99],
                    ['email', 'Email address', 'email', 'email', 254],
                    ['phone', 'Phone number', 'tel', 'tel', 32],
                ];
                foreach ($contactFields as [$field, $label, $type, $autocomplete, $max]) {
                    $required = true;
                    $conditional = false;
                    require dirname(__DIR__) . '/partials/checkout-field.php';
                }
                ?>
            </div>
        </section>
        <section aria-labelledby="fulfilment-title">
            <h2 id="fulfilment-title">Delivery or pickup</h2>
            <div class="checkout-field">
                <label for="method">How would you like to receive your order? *</label>
                <select id="method" name="method" required <?= isset($errors['method']) ? 'aria-invalid="true" aria-describedby="error-method"' : '' ?>>
                    <option value="">Choose a method</option>
                    <option value="delivery" <?= $values['method'] === 'delivery' ? 'selected' : '' ?> <?= !$quote['zones'] ? 'disabled' : '' ?>>Delivery<?= !$quote['zones'] ? ' — currently unavailable' : '' ?></option>
                    <option value="pickup" <?= $values['method'] === 'pickup' ? 'selected' : '' ?> <?= $quote['pickup_details'] === '' ? 'disabled' : '' ?>>Pickup<?= $quote['pickup_details'] === '' ? ' — details awaiting confirmation' : ' — free' ?></option>
                </select>
                <?php if (isset($errors['method'])): ?>
                    <p class="checkout-field-error" id="error-method"><?= View::escape($errors['method']) ?></p>
                <?php endif; ?>
            </div>

            <fieldset class="checkout-delivery" id="delivery-fields">
                <legend>Delivery address</legend>
                <p>Your contact name and phone above will be used for delivery.</p>
                <div class="checkout-field">
                    <label for="zone">Delivery zone *</label>
                    <select id="zone" name="zone" <?= isset($errors['zone']) ? 'aria-invalid="true" aria-describedby="error-zone"' : '' ?>>
                        <option value="">Choose a delivery zone</option>
                        <?php foreach ($quote['zones'] as $zone): ?>
                            <option value="<?= (int) $zone['id'] ?>" data-fee="<?= Money::pesewas($zone['delivery_fee']) ?>" <?= (string) $zone['id'] === $values['zone'] ? 'selected' : '' ?>>
                                <?= View::escape($zone['zone_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['zone'])): ?>
                        <p class="checkout-field-error" id="error-zone"><?= View::escape($errors['zone']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="checkout-field-grid">
            <?php if ($hasLocations): ?>
                <div class="checkout-field">
                    <label for="location">City or town *</label>
                    <select id="location" name="location" <?= isset($errors['location']) ? 'aria-invalid="true" aria-describedby="error-location"' : '' ?>>
                        <option value="">Choose a city or town</option>
                        <?php foreach ($quote['zones'] as $zone): ?>
                            <?php if (empty($locationsByZone[$zone['id']])) continue; ?>
                            <optgroup label="<?= View::escape($zone['zone_name']) ?>" data-zone="<?= (int) $zone['id'] ?>">
                                <?php foreach ($locationsByZone[$zone['id']] as $location): ?>
                                    <option value="<?= (int) $location['id'] ?>" data-fee="<?= Money::pesewas($location['delivery_fee']) ?>" <?= (string) $zone['id'] === $values['zone'] && (string) $location['id'] === $values['location'] ? 'selected' : '' ?>>
                                        <?= View::escape($location['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['location'])): ?>
                        <p class="checkout-field-error" id="error-location"><?= View::escape($errors['location']) ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php
            $addressFields = [
                ['city','City or town','address-level2',200,true],
                ['street','Street or area','address-line1',200,true],
                ['building','House or building','address-line2',200,false],
                ['gps','GhanaPost GPS digital address','',20,false],
                ['landmark','Nearby landmark','',200,false],
                ['instructions','Delivery instructions','',600,false],
            ];
            foreach ($addressFields as [$field,$label,$autocomplete,$max,$required]) {
                if ($field === 'city' && $hasLocations) continue;
                $type = 'text';
                $conditional = true;
                require dirname(__DIR__) . '/partials/checkout-field.php';
            }
            ?>
                </div>
                <?php if (isset($errors['address'])): ?>
                    <p class="checkout-field-error"><?= View::escape($errors['address']) ?></p>
                <?php endif; ?>
            </fieldset>
            <?php if ($quote['pickup_details'] !== ''): ?>
                <div id="pickup-information" class="checkout-pickup">
                    <h3>Free store pickup</h3>
                    <p><strong><?= CheckoutController::PICKUP_ESTIMATE ?></strong></p>
                    <p class="description"><?= View::escape($quote['pickup_details']) ?></p>
                </div>
            <?php endif; ?>
        </section>
        <section aria-labelledby="checkout-payment-title">
            <h2 id="checkout-payment-title">Payment</h2>
            <?php if ($paymentChannels): ?>
                <p>After reviewing your order, you’ll continue to Paystack checkout for <?= View::escape(implode(' or ', array_map(static fn(string $channel): string => $channel === 'card' ? 'card' : 'Mobile Money', $paymentChannels))) ?> payment.</p>
            <?php else: ?>
                <p>Online payment is currently unavailable. You can review and save a pending order.</p>
            <?php endif; ?>
        </section>
    </form>
    <aside class="checkout-summary" aria-labelledby="order-summary-title">
        <?php require dirname(__DIR__) . '/partials/checkout-summary.php'; ?>
        <p class="muted checkout-summary-note" id="checkout-total-note" role="status">You’ll confirm the final total on the next step.</p>
        <a class="checkout-support-link" href="/contact">Get help with checkout</a>
        <?php if ($locationsByZone): ?>
            <details class="checkout-zone-guide">
                <summary class="checkout-zone-guide-title">
                    <span>Delivery zones and towns</span>
                    <span class="checkout-zone-guide-chevron" aria-hidden="true"></span>
                </summary>
                <div class="checkout-zone-guide-list">
                    <?php foreach ($quote['zones'] as $zone): ?>
                        <?php
                        $zoneTowns = $locationsByZone[$zone['id']] ?? [];
                        if (!$zoneTowns) continue;
                        ?>
                        <details class="checkout-zone-guide-zone" name="checkout-delivery-zone-guide">
                            <summary>
                                <span><?= View::escape($zone['zone_name']) ?></span>
                                <span class="checkout-zone-guide-fee"><?= Money::format($zone['delivery_fee']) ?></span>
                                <span class="checkout-zone-guide-chevron" aria-hidden="true"></span>
                            </summary>
                            <ul>
                                <?php foreach ($zoneTowns as $location): ?>
                                    <li>
                                        <span><?= View::escape($location['name']) ?></span>
                                        <?php if ($location['delivery_fee'] !== $zone['delivery_fee']): ?>
                                            <strong class="checkout-zone-guide-special"><?= Money::format($location['delivery_fee']) ?></strong>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>
    </aside>
    <div class="checkout-actions">
        <?php if ($quote['zones'] || $quote['pickup_details'] !== ''): ?>
            <button type="submit" form="checkout-details-form" class="checkout-next">Review order</button>
        <?php else: ?>
            <p class="form-error">Checkout is unavailable until delivery zones or confirmed pickup information are configured.</p>
        <?php endif; ?>
    </div>
</div>
