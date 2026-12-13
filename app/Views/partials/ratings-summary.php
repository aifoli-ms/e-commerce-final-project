<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short HTML section formatting the average rating and review count.
 *
 * My contribution:
 * - I wrote this ratings summary section for Delish by Harness
 *   product pages.
 */
// Display the average rating and review count for a product.
?><div class="ratings-summary">
    <p><strong><?= $summaryAverage ?> out of 5</strong><br><?= $summaryCount ?> <?= $summaryLabel ?> <?= $summaryCount ===
 1
     ? 'review'
     : 'reviews' ?></p>
    <ul aria-label="Rating distribution">
        <?php for ($stars = 5; $stars >= 1; $stars--): ?>
        <?php $count = (int) ($summaryDistribution[$stars] ?? 0); ?>
            <li><span><?= $stars ?> <?= $stars === 1
     ? 'star'
     : 'stars' ?></span><meter min="0" max="<?= $summaryCount ?>" value="<?= $count ?>" aria-hidden="true"></meter><span><?= $count ?></span></li>
        <?php endfor; ?>
    </ul>
</div>
