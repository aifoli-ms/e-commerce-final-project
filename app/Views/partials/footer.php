<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the footer view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this page section by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display shared store, support, and payment information at the bottom of the page.

use App\Core\View;

$contact = $publishedContent['contact'] ?? [];
$hasContact = array_filter(
    array_intersect_key($contact, array_flip(['phone', 'whatsapp', 'email', 'address', 'social_url'])),
);
?>
<footer class="site-footer">
    <div class="site-footer-inner">
        <div class="site-footer-grid">
            <div class="site-footer-brand">
                <a class="brand" href="/">Delish <span>by Harness</span></a>
                <p>Ghanaian pantry favourites from Harness Goldys Enterprise.</p>
            </div>

            <?php if (empty($checkoutPage)): ?>
                <nav class="site-footer-section" aria-label="Explore Delish">
                    <h2>Explore</h2>
                    <a href="/shop"<?= $currentPath === '/shop' ? ' aria-current="page"' : '' ?>>Shop all</a>
                    <?php foreach ($navCategories as $category): ?>
                        <?php $path = isset($category['slug'])
                            ? '/category/' . $category['slug']
                            : '/shop?category=' . (int) $category['id']; ?>
                        <a href="<?= View::escape($path) ?>"<?= $currentPath === $path
    ? ' aria-current="page"'
    : '' ?>><?= View::escape($category['label']) ?></a>
                    <?php endforeach; ?>
                    <a href="/about"<?= $currentPath === '/about' ? ' aria-current="page"' : '' ?>>About us</a>
                </nav>
            <?php endif; ?>

            <nav class="site-footer-section" aria-label="Customer support">
                <h2>Customer support</h2>
                <a href="/contact"<?= $currentPath === '/contact' ? ' aria-current="page"' : '' ?>>Contact us</a>
                <a href="/track-order"<?= $currentPath === '/track-order'
                    ? ' aria-current="page"'
                    : '' ?>>Track order</a>
                <a href="/delivery"<?= $currentPath === '/delivery' ? ' aria-current="page"' : '' ?>><?= isset(
    $publishedContent['delivery'],
)
    ? 'Delivery and pickup policy'
    : 'Delivery and pickup' ?></a>
                <a href="/faq"<?= $currentPath === '/faq' ? ' aria-current="page"' : '' ?>>FAQs</a>
            </nav>

            <?php if ($hasContact): ?>
                <section class="site-footer-section" aria-labelledby="footer-contact-title">
                    <h2 id="footer-contact-title">Get in touch</h2>
                    <?php if (!empty($contact['address'])): ?>
                        <p class="site-footer-address"><?= View::escape($contact['address']) ?></p>
                    <?php endif; ?>
                    <?php require __DIR__ . '/contact-links.php'; ?>
                </section>
            <?php endif; ?>
        </div>

        <div class="site-footer-bottom">
            <p>© <?= gmdate('Y') ?> Harness Goldys Enterprise</p>
            <?php if (isset($publishedContent['privacy']) || isset($publishedContent['terms'])): ?>
                <nav aria-label="Legal policies">
                    <?php foreach (
                        ['privacy' => 'Privacy policy', 'terms' => 'Terms and conditions']
                        as $policy => $label
                    ): ?>
                        <?php if (isset($publishedContent[$policy])): ?>
                            <a href="/<?= $policy ?>"<?= $currentPath === '/' . $policy
    ? ' aria-current="page"'
    : '' ?>><?= $label ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?php if ($footerPaymentChannels): ?>
                <?php $channels = array_map(
                    static fn(string $channel): string => $channel === 'card' ? 'card payments' : 'Mobile Money',
                    $footerPaymentChannels,
                ); ?>
                <p>Paystack <?= ($storeConfig['paystack']['mode'] ?? 'test') === 'test'
                    ? 'test '
                    : '' ?>checkout · <?= View::escape(implode(' and ', $channels)) ?></p>
            <?php endif; ?>
        </div>
    </div>
</footer>
