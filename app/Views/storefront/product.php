<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the product view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show one product with its pack options, price, stock, purchase form, and reviews.

use App\Core\{CatalogueUrl, View, Money, Session};
$description = trim(
    str_replace(
        'Local development preview: stock quantities are simulated for testing.',
        '',
        $product['description'] ?? '',
    ),
);
$productDetails = json_decode($product['storefront_details'] ?? '{}', true);
$productPath = $canonical ?? '/product';
$productQuery = $productQuery ?? [];
$categoryName = $productCategory['label'] ?? $product['category_name'];
$categoryPath = isset($productCategory['slug']) ? '/category/' . $productCategory['slug'] : '/shop';
$inStock = $variant && $variant['stock_quantity'] > 0;
$limit = $inStock ? min(99, (int) $variant['stock_quantity']) : 1;
$unitPrice = $variant ? Money::pesewas($variant['price']) : 0;
?>
<script src="/assets/js/product.js" defer></script>
<nav class="breadcrumb product-breadcrumb" aria-label="Breadcrumb">
    <a href="/">Home</a><span aria-hidden="true"> / </span>
    <a href="<?= View::escape($categoryPath) ?>"><?= View::escape(
    $categoryName,
) ?></a><span aria-hidden="true"> / </span>
    <span aria-current="page"><?= View::escape($product['name']) ?></span>
</nav>

<article class="product-detail" data-product-detail>
    <figure class="product-gallery">
        <div class="product-image">
            <?php
            $image = $product['image_url'];
            $imageName = 'Delish packaging for ' . $product['name'];
            $priorityImage = true;
            $imageSizes = '(max-width: 767px) 92vw, 560px';
            require dirname(__DIR__) . '/partials/image.php';
            unset($priorityImage, $imageSizes);
            ?>
            <?php if ($asset): ?>
                <a class="product-photo-link" href="<?= View::escape(
                    $image,
                ) ?>" data-image-preview aria-label="Enlarge photo of <?= View::escape($product['name']) ?>"></a>
            <?php endif; ?>
        </div>
        <?php if ($asset): ?>
            <dialog class="product-photo-dialog" aria-label="Enlarged product photograph">
                <form method="dialog">
                    <button type="submit" autofocus>Close photo <span aria-hidden="true">×</span></button>
                </form>
            <img alt="<?= View::escape($imageName) ?>">
            </dialog>
        <?php endif; ?>
    </figure>

    <div class="product-purchase">
        <p class="eyebrow"><?= View::escape($categoryName) ?></p>
        <h1><?= View::escape($product['name']) ?></h1>
        <?php if (!empty($reviewCount)): ?>
        <?php
        $ratingSum = 0;
        foreach ($distribution as $stars => $total) {
            $ratingSum += $stars * $total;
        }
        $average = number_format($ratingSum / $reviewCount, 1);
        ?>
            <a class="text-link product-rating" href="#reviews-title">★ <?= $average ?> out of 5 · <?= $reviewCount ?> <?= $reviewCount ===
 1
     ? 'review'
     : 'reviews' ?></a>
        <?php endif; ?>
        <?php if (!empty($productDetails['short'])): ?>
            <p><?= View::escape($productDetails['short']) ?></p>
        <?php endif; ?>
        <?php if ($variant): ?>
            <div class="product-price-line">
                <p class="price" id="unit-price"><?= Money::cedis($unitPrice) ?></p>
                <p id="pack-stock" class="product-stock <?= $inStock
                    ? 'product-availability'
                    : 'muted' ?>" role="status"><?= $inStock
    ? (int) $variant['stock_quantity'] . ' in stock'
    : 'Out of stock' ?></p>
            </div>
            <div class="pack-selection">
                <p id="pack-options-title">Pack size</p>
                <div class="pack-options" id="pack-options" role="group" aria-labelledby="pack-options-title">
                    <?php foreach ($product['variants'] as $pack): ?>
                <?php
                $packId = (int) $pack['id'];
                $packQuery = array_replace($productQuery, ['variant' => $packId]);
                if ($productPath === '/product') {
                    $packQuery['id'] = (int) $product['id'];
                }
                $packTag = $pack['stock_quantity'] > 0 ? 'a' : 'span';
                ?>
                <<?= $packTag ?> class="pack-option"
                    <?= $packTag === 'a'
                        ? 'href="' . View::escape(CatalogueUrl::listing($productPath, $packQuery)) . '"'
                        : 'aria-disabled="true"' ?>
                    data-variant="<?= $packId ?>"
                    data-pesewas="<?= Money::pesewas($pack['price']) ?>"
                    data-stock="<?= (int) $pack['stock_quantity'] ?>"
                    data-size="<?= View::escape($pack['size']) ?>"
                    data-sku="<?= View::escape($pack['sku'] ?? '') ?>"
                    <?= (int) $variant['id'] === $packId ? 'aria-current="true"' : '' ?>>
                    <strong><?= View::escape($pack['size']) ?></strong>
                    <span><?= $packTag === 'a' ? Money::cedis(Money::pesewas($pack['price'])) : 'Out of stock' ?></span>
                </<?= $packTag ?>>
                    <?php endforeach; ?>
                </div>
            </div>
            <form method="post" action="/actions/cart_action.php" id="product-add">
                <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                <input type="hidden" name="variant_id" value="<?= (int) $variant['id'] ?>">
                <input type="hidden" name="action" value="add">
                <?php if ($productPath !== '/product'): ?>
                    <input type="hidden" name="back" value="<?= View::escape(
                        CatalogueUrl::listing($productPath, $productQuery),
                    ) ?>">
                <?php endif; ?>
                <div class="product-quantity-row">
                    <div>
                        <label for="quantity">Quantity</label>
                        <div class="quantity-controls">
                            <button type="button" class="secondary" data-quantity-step="-1" aria-label="Decrease quantity" hidden>−</button>
                            <input id="quantity" name="quantity" type="number" min="1" max="<?= $limit ?>" step="1" value="1" required <?= $inStock
    ? ''
    : 'disabled' ?>>
                            <button type="button" class="secondary" data-quantity-step="1" aria-label="Increase quantity" hidden>+</button>
                        </div>
                    </div>
                </div>
                <div class="product-subtotal"><output id="product-subtotal" for="quantity" aria-label="Subtotal"><?= $inStock
                    ? Money::cedis($unitPrice)
                    : '—' ?></output></div>
                <button class="product-add-button" type="submit" <?= $inStock ? '' : 'disabled' ?>>Add to cart</button>
                <p class="sr-only" role="status" data-cart-progress></p>
            </form>
        <?php else: ?>
            <p class="notice">No sizes are currently available.</p>
            <button type="button" disabled>Add to cart</button>
        <?php endif; ?>
        <?php if ($variant || $description !== ''): ?>
            <details class="product-disclosure" open>
                <summary>Product details</summary>
                <?php if ($description !== ''): ?>
                    <p class="description"><?= View::escape($description) ?></p>
                <?php endif; ?>
                <?php if ($variant): ?>
                    <dl class="pack-details">
                        <div>
                            <dt>Selected pack</dt>
                            <dd id="pack-size"><?= View::escape($variant['size']) ?></dd>
                        </div>
                        <?php if (!empty($variant['sku'])): ?>
                            <div>
                                <dt>Product reference</dt>
                                <dd id="pack-sku"><?= View::escape($variant['sku']) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                <?php endif; ?>
            </details>
        <?php endif; ?>

        <?php foreach (
            [
                'ingredients' => 'Ingredients',
                'nutrition' => 'Nutrition',
                'allergens' => 'Allergens',
                'preparation' => 'Preparation',
                'storage' => 'Storage',
            ]
            as $key => $label
        ): ?>
            <?php if (!empty($productDetails[$key])): ?>
                <details class="product-disclosure">
                    <summary><?= $label ?></summary>
                    <p class="description"><?= View::escape($productDetails[$key]) ?></p>
                </details>
            <?php endif; ?>
        <?php endforeach; ?>
        <details class="product-disclosure">
            <summary>Delivery and pickup</summary>
            <?php if (!empty($zones)): ?>
                <p>Delivery fees by zone</p>
                <dl class="zone-fees">
                    <?php foreach ($zones as $zone): ?>
                        <div>
                            <dt><?= View::escape($zone['zone_name']) ?></dt>
                            <dd><?= Money::cedis(Money::pesewas($zone['delivery_fee'])) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            <?php else: ?>
                <p>Delivery is currently unavailable.</p>
            <?php endif; ?>
            <?php if (!empty($pickupDetails)): ?>
                <p class="description">Free pickup. <?= View::escape($pickupDetails) ?></p>
            <?php else: ?>
                <p>Pickup is currently unavailable.</p>
            <?php endif; ?>
        </details>
        <details class="product-disclosure">
            <summary>Payment options</summary>
            <?php if (!empty($paymentChannels)): ?>
                <p>Paystack checkout supports <?= View::escape(
                    implode(
                        ' and ',
                        array_map(
                            static fn(string $channel): string => $channel === 'card' ? 'cards' : 'Mobile Money',
                            $paymentChannels,
                        ),
                    ),
                ) ?>.</p>
            <?php else: ?>
                <p>Online payments are currently unavailable.</p>
            <?php endif; ?>
        </details>
    </div>
</article>

<?php require dirname(__DIR__) . '/partials/reviews.php'; ?>

<?php if (!empty($related)): ?>
    <section class="home-section" aria-labelledby="related-title">
        <h2 id="related-title">More from Delish</h2>
        <div class="product-grid related-products">
            <?php foreach ($related as $item): ?>
        <?php $link = CatalogueUrl::listing(CatalogueUrl::product($item), ['back' => $returnPath ?? null]); ?>
                <article class="product-card">
                    <a class="product-image" href="<?= View::escape($link) ?>" aria-label="<?= View::escape(
    $item['name'],
) ?>">
                <?php
                $image = $item['image_url'];
                $imageName = $item['name'];
                require dirname(__DIR__) . '/partials/image.php';
                ?>
                    </a>
                    <p class="eyebrow"><?= View::escape($item['category_name']) ?></p>
                    <h3><a href="<?= View::escape($link) ?>"><?= View::escape($item['name']) ?></a></h3>
                    <?php if ($item['starting_price'] !== null): ?>
                        <p>From <?= Money::cedis(Money::pesewas($item['starting_price'])) ?></p>
                    <?php endif; ?>
                    <a class="text-link" href="<?= View::escape($link) ?>">View options</a>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
