<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the faq view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display standard shopping answers together with published questions and answers.

use App\Core\View;

$publishedQuestions = [];
foreach (preg_split('/\R\s*\R/', trim($entry['body'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $item) {
    $parts = preg_split('/\R/', $item, 2);
    if (count($parts) === 2 && trim($parts[0]) !== '' && trim($parts[1]) !== '') {
        $publishedQuestions[] = $parts;
    }
}
?>
<div class="support-intro">
    <h1>Frequently asked questions</h1>
    <p>Find help with shopping, payments, delivery, and your Delish account.</p>
</div>

<div class="faq-topics">
    <section class="faq-group" aria-labelledby="faq-shopping-title">
        <h2 id="faq-shopping-title">Shopping and your account</h2>
        <details>
            <summary>How do I place an order?</summary>
            <p>Choose a product and pack size, add it to your cart, and follow the checkout steps. You can check out as a guest.</p>
        </details>
        <details>
            <summary>Where can I check ingredients, allergens, or storage instructions?</summary>
            <p>Check the label on the specific pack. If you still have a question, <a href="/contact">contact Delish support</a> with the product name and pack size.</p>
        </details>
        <details>
            <summary>What can I do with my Delish account?</summary>
            <p>Visit <a href="/account">your account</a> to see past orders or change your password.</p>
        </details>
    </section>

    <section class="faq-group" aria-labelledby="faq-orders-title">
        <h2 id="faq-orders-title">Payments and delivery</h2>
        <details>
            <summary>Which payment methods are available?</summary>
            <?php if ($channels): ?>
                <?php $methods = array_map(
                    static fn(string $channel): string => $channel === 'card' ? 'card payments' : 'Mobile Money',
                    $channels,
                ); ?>
                <p>Paystack checkout currently offers <?= View::escape(implode(' and ', $methods)) ?>.</p>
            <?php else: ?>
                <p>Online payment is currently unavailable.</p>
            <?php endif; ?>
        </details>
        <details>
            <summary>Where do you deliver, and can I pick up my order?</summary>
            <p>See <a href="/delivery">delivery and pickup</a> for available locations and fees. Your final delivery fee is shown before payment.</p>
        </details>
        <details>
            <summary>How do I track an order?</summary>
            <p>Open <a href="/track-order">Track order</a> and enter your order reference. Sign in to the account you used to buy, or use the same browser session if you checked out as a guest.</p>
        </details>
        <details>
            <summary>Where can I get help with an item I ordered?</summary>
            <p><a href="/contact">Contact Delish support</a> with your order reference, product name, and pack size.</p>
        </details>
    </section>
</div>

<?php if ($publishedQuestions): ?>
    <section class="faq-group faq-additional" aria-labelledby="faq-additional-title">
        <h2 id="faq-additional-title">More questions</h2>
        <?php foreach ($publishedQuestions as [$question, $answer]): ?>
            <details>
                <summary><?= View::escape($question) ?></summary>
                <p class="description"><?= View::escape($answer) ?></p>
            </details>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<div class="support-contact">
    <h2>Still need help?</h2>
    <a class="button secondary" href="/contact">Contact us</a>
</div>
