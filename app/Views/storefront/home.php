<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the home view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show featured products, category cards, reviews, and the main store introduction.
 use App\Core\View;
$homeCopy = \App\Models\StorefrontContent::published()['home'] ?? [];
?>
<section class="hero home-hero">
    <div>
        <p class="eyebrow">Delish by Harness</p>
        <h1><?= View::escape($homeCopy['heading'] ?? '' ?: 'Ghanaian pantry favourites') ?></h1>
        <p><?= View::escape(
            $homeCopy['intro'] ?? '' ?:
            'From cereal at breakfast to coconut oil in the kitchen, explore the Delish range for everyday meals.',
        ) ?></p>
        <a class="button" href="/shop">Shop now</a>
    </div>
    <div class="product-image hero-photo">
        <?php
        $image = '/assets/images/Delish_Honey_Multipack_Ghana.png';
        $imageName = 'An assortment of Delish honey bottles and jars';
        $priorityImage = true;
        $imageSizes = '(max-width: 767px) 92vw, 560px';
        require dirname(__DIR__) . '/partials/image.php';
        unset($priorityImage, $imageSizes);
        ?>
    </div>
</section>

<?php if ($categories): ?>
    <section class="home-section" id="shop-by-category">
        <h2>Shop by category</h2>
        <div class="category-grid">
            <?php foreach ($categories as $item): ?>
                <a class="category-card" href="/category/<?= View::escape($item['slug']) ?>">
                <?php if (isset($item['image_url'])): ?>
                    <div class="product-image">
                <?php
                $image = $item['image_url'];
                $imageName = '';
                require dirname(__DIR__) . '/partials/image.php';
                ?>
                    </div>
                <?php endif; ?>
            <span><?= View::escape($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php foreach (['Featured products' => $featured, 'More from Delish' => $collection] as $heading => $products): ?>
    <?php if ($products): ?>
        <section class="home-section">
            <h2><?= View::escape($heading) ?></h2>
    <?php require dirname(__DIR__) . '/partials/products.php'; ?>
            <a class="button secondary view-all" href="/shop">View all products</a>
        </section>
    <?php endif; ?>
<?php endforeach; ?>

<section class="home-section" aria-labelledby="shopping-title">
    <h2 id="shopping-title">Shopping with Delish</h2>
    <div class="home-info">
        <div>
            <h3>Choose your pack</h3>
            <p>Check each product page for pack sizes, prices and availability before adding it to your cart.</p>
        </div>
        <div>
            <h3>Delivery and pickup</h3>
            <p>Checkout shows available delivery zones and fees.<?= $pickupDetails !== ''
                ? ' Pickup is available.'
                : '' ?></p>
            <?php if ($pickupDetails !== ''): ?>
                <p class="description"><?= View::escape($pickupDetails) ?></p>
            <?php endif; ?>
        </div>
        <div>
            <h3>Paystack checkout</h3>
            <?php if ($paymentChannels): ?>
                <p>Pay securely with Paystack using <?= View::escape(
                    implode(
                        ' and ',
                        array_map(
                            static fn(string $channel): string => $channel === 'card'
                                ? 'card payments'
                                : 'Mobile Money',
                            $paymentChannels,
                        ),
                    ),
                ) ?>.</p>
            <?php else: ?>
                <p>Online payments are currently unavailable.</p>
            <?php endif; ?>
        </div>
    </div>
</section>
<section class="home-section home-story" id="about">
    <div>
        <h2>About Delish by Harness</h2>
        <p>Delish by Harness is a Ghanaian food brand from Harness Goldys Enterprise. The range includes honey, cereals, coconut oil, palm oil and brown sugar.</p>
    </div>
</section>
<?php if ($reviews): ?>
    <section class="home-section" aria-labelledby="home-reviews">
        <h2 id="home-reviews">Verified customer reviews</h2>
        <div class="review-list">
            <?php foreach ($reviews as $review): ?>
                <article class="customer-review">
                    <h3><?= (int) $review['rating'] ?> out of 5</h3>
                    <a href="/product?id=<?= (int) $review['product_id'] ?>"><?= View::escape(
    $review['product_name'],
) ?></a>
                    <?php if ($review['comment'] !== null): ?>
                        <p class="description"><?= View::escape($review['comment']) ?></p>
                    <?php endif; ?>
                    <p class="muted"><strong><?= View::escape($review['reviewer']) ?></strong></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
