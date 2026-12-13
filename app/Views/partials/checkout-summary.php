<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the checkout summary view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 60% of this page section by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display ordered items, subtotal, delivery fee, and the current checkout total.
 use App\Core\{Money, View}; ?>
<h2 id="order-summary-title">Order summary</h2>
<ul class="checkout-order-items">
    <?php foreach ($summaryCart['items'] as $item): ?>
        <li>
            <div class="product-image">
            <?php
            $image = $item['image_url'] ?? null;
            $imageName = $item['name'];
            require __DIR__ . '/image.php';
            ?>
            </div>
            <div>
                <h3><?= View::escape($item['name']) ?></h3>
                <p><?= View::escape($item['size']) ?></p>
                <p><?= (int) $item['quantity'] ?> × <?= Money::cedis(Money::pesewas($item['price'])) ?></p>
            </div>
        <strong><?= Money::cedis(Money::pesewas($item['price']) * (int) $item['quantity']) ?></strong>
        </li>
    <?php endforeach; ?>
</ul>
<dl class="checkout-totals">
    <div>
        <dt>Subtotal</dt>
        <dd><?= Money::cedis($summaryCart['subtotal']) ?></dd>
    </div>
    <div>
        <dt>Delivery fee</dt>
        <dd id="checkout-fee"><?= $summaryFee === null
            ? 'Calculated after selection'
            : Money::cedis($summaryFee) ?></dd>
    </div>
    <div class="checkout-grand-total">
        <dt><?= $summaryFee === null ? 'Total before delivery' : 'Total' ?></dt>
        <dd><output id="checkout-total"><?= Money::cedis($summaryCart['subtotal'] + ($summaryFee ?? 0)) ?></output></dd>
    </div>
</dl>
