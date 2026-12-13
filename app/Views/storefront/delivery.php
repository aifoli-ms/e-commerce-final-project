<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the delivery view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display delivery zones, locations, fees, and available pickup instructions.

use App\Core\{Money, View};
use App\Controllers\CheckoutController;

$locationsByZone = [];
$nationwideAvailable = false;
$pickupAvailable = trim($pickup) !== '';
foreach ($locations as $location) {
    $locationsByZone[$location['zone_id']][] = $location;
    if ($location['name'] === 'Rest of Ghana' && $location['estimate_days_max'] !== null) {
        $nationwideAvailable = true;
    }
}
?>
<div class="support-intro">
    <h1>Delivery and pickup</h1>
    <p>Check delivery fees for your area or find out where to collect your order.</p>
    <?php if ($zones || $pickupAvailable): ?>
        <nav class="delivery-jump" aria-label="Fulfilment options">
            <?php if ($zones): ?><a href="#delivery-rates-title">Delivery rates</a><?php endif; ?>
            <?php if ($pickupAvailable): ?><a href="#delivery-pickup-title">Store pickup</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

<div class="delivery-options">
    <section class="support-panel" aria-labelledby="delivery-rates-title">
        <h2 id="delivery-rates-title">Delivery rates</h2>
        <?php if ($zones): ?>
            <p>Select your <?= $locations ? 'location' : 'delivery zone' ?> at checkout to see your delivery fee before paying.</p>
            <?php if ($nationwideAvailable): ?>
                <p class="delivery-estimate"><strong>Rest of Ghana</strong> · <?= View::escape(CheckoutController::NATIONAL_ESTIMATE) ?></p>
            <?php endif; ?>
            <ul class="delivery-rate-list">
                <?php foreach ($zones as $zone): ?>
                    <?php $zoneLocations = $locationsByZone[$zone['id']] ?? []; ?>
                    <li>
                        <div class="delivery-rate-heading">
                            <span><?= View::escape($zone['zone_name']) ?></span>
                            <strong><?= Money::cedis(Money::pesewas($zone['delivery_fee'])) ?></strong>
                        </div>
                        <?php if ($zoneLocations): ?>
                            <details>
                                <summary>View locations in <?= View::escape($zone['zone_name']) ?></summary>
                                <ul class="delivery-location-list">
                                    <?php foreach ($zoneLocations as $location): ?>
                                        <li><?= View::escape($location['name']) ?><?php if ($location['delivery_fee'] !== $zone['delivery_fee']): ?> · <?= Money::format($location['delivery_fee']) ?><?php endif; ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p>Delivery is currently unavailable.</p>
        <?php endif; ?>
    </section>

    <section class="support-panel support-pickup" aria-labelledby="delivery-pickup-title">
        <div class="delivery-pickup-heading">
            <h2 id="delivery-pickup-title">Store pickup</h2>
            <?php if ($pickupAvailable): ?>
                <span class="delivery-pickup-price">Free pickup</span>
            <?php endif; ?>
        </div>
        <?php if ($pickupAvailable): ?>
            <p><strong><?= View::escape(CheckoutController::PICKUP_ESTIMATE) ?></strong></p>
            <p class="description"><?= View::escape($pickup) ?></p>
            <p>Choose pickup at checkout and keep your order reference handy when collecting.</p>
        <?php else: ?>
            <p>Pickup is currently unavailable.</p>
        <?php endif; ?>
    </section>
</div>

<?php if ($entry): ?>
    <section class="support-panel delivery-policy" aria-labelledby="delivery-policy-title">
        <h2 id="delivery-policy-title">Delivery and pickup policy</h2>
        <p class="muted">
            Effective <time datetime="<?= View::escape($entry['effective']) ?>"><?= View::escape($entry['effective']) ?></time>
            · Updated <?= View::escape(substr($entry['published_at'], 0, 10)) ?>
        </p>
        <p class="description"><?= View::escape($entry['body']) ?></p>
    </section>
<?php endif; ?>

<div class="support-contact">
    <h2>Need help with delivery or pickup?</h2>
    <a class="button secondary" href="/contact">Contact us</a>
</div>
