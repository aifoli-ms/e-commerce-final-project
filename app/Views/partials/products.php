<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the products view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this page section by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display product cards with prices, availability, and any quick-add forms.

use App\Core\{CatalogueUrl, View, Money, Session};
$isCatalogue = isset($listingReturn);
$hasFilters = !empty($activeFilters) || ($isCatalogue && !$catalogueEmpty);
?>
<?php if (!$products): ?>
    <div class="empty-state">
        <h2><?= $hasFilters ? 'No matching products' : 'No products to show yet' ?></h2>
        <p><?= $hasFilters ? 'Try a different search or browse all products.' : 'Check back for product sizes, prices and availability.' ?></p>
        <?php if ($hasFilters): ?><a href="/shop">Browse all products</a><?php endif; ?>
    </div>
<?php else: ?>
    <div class="product-grid<?= $isCatalogue ? ' catalogue-grid' : '' ?>">
        <?php foreach ($products as $item): ?>
<?php
$details = CatalogueUrl::listing(CatalogueUrl::product($item), ['back' => $listingReturn ?? null]);
$rating = $ratings[$item['id']] ?? null;
$cardHeading = empty($homePage) ? 'h2' : 'h3';
$chooseVariant = $isCatalogue && (int) $item['active_variant_count'] > 1;
?>
            <article class="product-card">
                <a class="product-image" href="<?= View::escape($details) ?>">
        <?php $image = $item['image_url']; $imageName = $item['name']; require __DIR__ . '/image.php'; ?>
                <?php if (!$asset): ?><span class="sr-only"><?= View::escape($item['name']) ?></span><?php endif; ?>
                </a>
                <div class="product-card-content">
                    <p class="eyebrow"><?= View::escape($item['category_name'] === 'Cereal' ? 'Cereals' : $item['category_name']) ?></p>
        <<?= $cardHeading ?>><a href="<?= View::escape($details) ?>"><?= View::escape($item['name']) ?></a></<?= $cardHeading ?>>
                    <?php if ($item['starting_price'] !== null): ?>
                        <p class="product-card-price"><?= $item['single_size'] === null ? 'From ' : '' ?>GH₵<?= substr(Money::format($item['starting_price']), 4) ?>
            <?= $item['single_size'] === null ? '' : ' · ' . View::escape($item['single_size']) ?></p>
                    <?php endif; ?>
                    <?php if ($rating): ?>
                        <p class="muted"><?= View::escape($rating['rating']) ?> out of 5 · <?= (int) $rating['review_count'] ?> verified <?= (int) $rating['review_count'] === 1 ? 'review' : 'reviews' ?></p>
                    <?php endif; ?>
                    <?php if ($item['in_stock']): ?>
                        <p class="product-availability"><?= $item['single_size'] === null ? 'Available in selected sizes' : 'In stock' ?></p>
                    <?php else: ?>
                        <p><span class="stock-badge"><?= $item['starting_price'] !== null ? 'Out of stock' : 'Currently unavailable' ?></span></p>
                    <?php endif; ?>

                    <div class="product-card-actions">
                        <?php if ($item['in_stock'] && ($chooseVariant || $item['single_variant_id'] !== null)): ?>
                            <form method="post" action="/actions/cart_action.php" class="quick-add">
                                <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                                <input type="hidden" name="quantity" value="1">
                                <?php if ($isCatalogue): ?>
                                    <input type="hidden" name="back" value="<?= View::escape($listingReturn) ?>">
                                <?php endif; ?>
                                <?php if ($chooseVariant): ?>
                                    <label for="pack-<?= (int) $item['id'] ?>">Choose a pack</label>
                                    <select name="variant_id" id="pack-<?= (int) $item['id'] ?>" required>
                                        <option value="">Select a pack</option>
                                        <?php foreach ($item['variants'] as $variant): ?>
                                            <option value="<?= (int) $variant['id'] ?>" <?= $variant['stock_quantity'] <= 0 ? 'disabled' : '' ?>>
                        <?= View::escape($variant['size']) ?> · GH₵<?= substr(Money::format($variant['price']), 4) ?><?= $variant['stock_quantity'] <= 0 ? ' · Out of stock' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="hidden" name="variant_id" value="<?= (int) $item['single_variant_id'] ?>">
                                <?php endif; ?>
                                <button type="submit" name="action" value="add" aria-label="Add <?= View::escape($item['name']) ?> to cart">Add to cart</button>
                            </form>
                        <?php elseif ($isCatalogue && count($item['variants']) > 1): ?>
                            <p class="muted"><?= View::escape(implode(' · ', array_column($item['variants'], 'size'))) ?></p>
                        <?php endif; ?>
                        <?php if (!$isCatalogue && $item['in_stock'] && $item['single_variant_id'] === null): ?>
                            <a class="button" href="<?= View::escape($details) ?>">Choose a size</a>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
