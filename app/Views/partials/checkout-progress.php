<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short static step-indicator section for checkout pages.
 *
 * My contribution:
 * - I wrote this checkout progress section for the
 *   Delish by Harness checkout flow.
 */
// Display the checkout steps and indicate the current step.
?><nav class="checkout-progress" aria-label="Checkout progress">
    <ol>
        <?php foreach ([1 => 'Details', 2 => 'Review', 3 => 'Payment'] as $step => $label): ?>
            <li<?= $step === $checkoutStep ? ' aria-current="step"' : '' ?>>
                <span class="checkout-step-number" aria-hidden="true"><?= $step ?></span>
                <?= $label ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
