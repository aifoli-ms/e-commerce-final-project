<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the contact template, helping organize the
 *   markup structure, safe output escaping, and inline comments.
 *
 * My contribution:
 * - I built the remaining 60% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display available contact methods and business details from the published content.

use App\Core\View;

$contact = $entry;
$hasContactLinks =
    !empty($contact['phone']) ||
    !empty($contact['whatsapp']) ||
    !empty($contact['email']) ||
    !empty($contact['social_url']);
$hasBusinessDetails = !empty($contact['address']) || !empty($contact['hours']);
?>
<div class="support-intro">
    <h1>Contact us</h1>
    <p>For help with an order, have your order reference ready. For product questions, include the product name and pack size.</p>
</div>

<div class="contact-details-grid">
    <section class="support-panel" aria-labelledby="contact-details-title">
        <h2 id="contact-details-title">Reach Delish</h2>
        <p class="contact-business-name">Harness Goldys Enterprise</p>
        <?php if ($hasContactLinks): ?>
            <div class="contact-channel-links">
                <?php require dirname(__DIR__) . '/partials/contact-links.php'; ?>
            </div>
        <?php else: ?>
            <p>Direct contact details are currently unavailable.</p>
        <?php endif; ?>

        <?php if ($hasBusinessDetails): ?>
            <dl class="contact-business-details">
                <?php if (!empty($contact['address'])): ?>
                    <div>
                        <dt>Business address</dt>
                        <dd><?= View::escape($contact['address']) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if (!empty($contact['hours'])): ?>
                    <div>
                        <dt>Operating hours</dt>
                        <dd><?= View::escape($contact['hours']) ?></dd>
                    </div>
                <?php endif; ?>
            </dl>
        <?php endif; ?>
        <?php if (!empty($contact['map_url'])): ?>
            <a class="contact-map-link" href="<?= View::escape(
                $contact['map_url'],
            ) ?>">View business location on a map</a>
        <?php endif; ?>
    </section>

    <?php if (trim($pickup) !== ''): ?>
        <section class="support-panel support-pickup" aria-labelledby="contact-pickup-title">
            <h2 id="contact-pickup-title">Collect an order</h2>
            <p class="description"><?= View::escape($pickup) ?></p>
            <a class="contact-map-link" href="/delivery">See pickup details</a>
        </section>
    <?php endif; ?>
</div>

<section class="contact-help" aria-labelledby="contact-help-title">
    <h2 id="contact-help-title">Order and shopping help</h2>
    <div class="contact-help-grid">
        <a class="contact-help-card" href="/track-order">
            <strong>Track an order</strong>
            <span>Check the status of a purchase using your order reference.</span>
        </a>
        <a class="contact-help-card" href="/delivery">
            <strong>Delivery and pickup</strong>
            <span>Check delivery fees and collection information.</span>
        </a>
        <a class="contact-help-card" href="/faq">
            <strong>Frequently asked questions</strong>
            <span>Find answers about products, payments and shopping.</span>
        </a>
    </div>
</section>
