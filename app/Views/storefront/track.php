<?php
/*
 * AI Contribution: 45%
 * Independent Contribution: 55%
 *
 * AI-assisted sections:
 * - AI assisted with 45% of the track view, helping structure the
 *   form inputs, accessibility attributes, and validation feedback.
 *
 * My contribution:
 * - I built the remaining 55% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Let a customer enter an order reference and show any access or validation message.
 use App\Core\View; ?>
<section class="information-page" aria-labelledby="track-order-title">
    <div class="support-intro">
        <h1 id="track-order-title">Track your order</h1>
        <p>Enter the reference from your order confirmation to check your order status.</p>
    </div>

    <div class="track-order-layout">
        <section class="support-panel" aria-labelledby="track-reference-title">
            <h2 id="track-reference-title">Find your order</h2>
            <?php if ($invalid): ?>
                <p class="form-error" id="reference-error" role="alert">Enter the full order reference, including the <strong>DH-</strong> prefix.</p>
            <?php elseif ($unavailable): ?>
                <p class="form-error" id="reference-error" role="alert">We couldn’t open this order. Check the reference and use the same account or browser session you used at checkout.</p>
            <?php endif; ?>

            <form class="stack-form track-order-form" action="/actions/track_order_action.php" method="get">
                <label for="reference">Order reference</label>
                <input id="reference" name="reference" value="<?= View::escape($reference) ?>" maxlength="60"
                    autocomplete="off" autocapitalize="characters" spellcheck="false" required
                    aria-describedby="reference-hint<?= $invalid || $unavailable ? ' reference-error' : '' ?>"
                    <?= $invalid ? 'aria-invalid="true"' : '' ?>>
                <p id="reference-hint">Find it on your order confirmation page. It starts with <strong>DH-</strong>.</p>
                <button type="submit">Track order</button>
            </form>
        </section>

        <aside class="support-panel track-order-help" aria-labelledby="track-help-title">
            <h2 id="track-help-title">Can’t find your reference?</h2>
            <p>If you signed in when you ordered, check your order history.</p>
            <a href="/account">View account orders</a>
            <a href="/contact">Contact support</a>
        </aside>
    </div>
</section>
