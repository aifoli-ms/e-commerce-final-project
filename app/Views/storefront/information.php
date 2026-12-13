<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the information view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 60% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Choose the store information section and include the relevant page content.
 use App\Core\View; ?>
<section class="information-page">
    <?php if ($section === 'about'): ?>
        <div class="information-hero">
            <div>
                <p class="eyebrow">Harness Goldys Enterprise</p>
                <h1>About Delish</h1>
                <p>Delish by Harness is a Ghanaian food brand. Our range includes honey, cereals, coconut oil, palm oil and brown sugar.</p>
                <div class="account-actions"><a class="button" href="/shop">Shop products</a><a class="text-link" href="/contact">Contact us</a></div>
            </div>
            <div class="product-image"><img src="/assets/images/Delish_Honey_Multipack_Ghana.webp" alt="Delish honey multipack packaging" width="640" height="640"></div>
        </div>
        <?php foreach (
            [
                'history' => 'Company background',
                'mission' => 'Mission',
                'vision' => 'Vision',
                'values' => 'Core values',
                'quality' => 'Product quality',
            ]
            as $key => $label
        ): ?>
            <?php if (!empty($entry[$key])): ?>
                <section class="home-section">
                    <h2><?= $label ?></h2>
                    <p class="description"><?= View::escape($entry[$key]) ?></p>
                </section>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php elseif ($section === 'contact'): ?>
        <?php require __DIR__ . '/contact.php'; ?>
    <?php elseif ($section === 'faq'): ?>
        <?php require __DIR__ . '/faq.php'; ?>
    <?php elseif ($section === 'delivery'): ?>
        <?php require __DIR__ . '/delivery.php'; ?>
    <?php else: ?>
        <h1><?= View::escape($title) ?></h1>
        <?php if ($entry): ?>
            <p>Effective <time datetime="<?= View::escape($entry['effective']) ?>"><?= View::escape(
    $entry['effective'],
) ?></time> · Updated <?= View::escape(substr($entry['published_at'], 0, 10)) ?></p>
            <p class="description"><?= View::escape($entry['body']) ?></p>
        <?php endif; ?>
        <a href="/contact">Contact and support</a>
    <?php endif; ?>
</section>
