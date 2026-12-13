<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the cart view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show cart items, quantity controls, totals, and the checkout link.

use App\Core\{CatalogueUrl, Money, Session, View};
$subtotal = $cart['subtotal'];
$subtotalValid = $subtotal <= 999999999999;
$unavailable = in_array(false, array_column($cart['items'], 'available'), true);
$itemLabel = $itemCount === 1 ? 'item' : 'items';
?>
<nav class="breadcrumb cart-breadcrumb" aria-label="Breadcrumb">
    <a href="/">Home</a><span aria-hidden="true"> / </span>
    <a href="/shop">Shop</a><span aria-hidden="true"> / </span>
    <span aria-current="page">Shopping cart</span>
</nav>
<div class="cart-heading">
    <div>
        <h1>Shopping cart</h1>
        <p><?= $itemCount ?> <?= $itemLabel ?></p>
    </div>
    <?php if ($cart['items']): ?><a class="text-link" href="/shop">Continue shopping</a><?php endif; ?>
</div>

<?php if (!$cart['items']): ?>
    <section class="empty-state cart-empty">
    <span class="cart-icon" aria-hidden="true"></span>
        <h2>Your cart is empty</h2>
        <p>Find something for your pantry in the Delish shop.</p>
        <a class="button" href="/shop">Shop products</a>
    </section>
<?php else: ?>
    <div class="cart-layout">
        <section class="cart-items" aria-labelledby="cart-items-title">
            <h2 class="sr-only" id="cart-items-title">Cart products</h2>
            <?php foreach ($cart['items'] as $item): ?>
        <?php
        $id = (int) $item['variant_id'];
        $quantity = (int) $item['quantity'];
        $productActive = (bool) $item['product_active'];
        $variantActive = (bool) $item['variant_active'];
        $max = $productActive && $variantActive ? min(99, (int) $item['stock_quantity']) : 0;
        $link = CatalogueUrl::listing(CatalogueUrl::product(['id' => $item['product_id'], 'name' => $item['name']]), [
            'variant' => $variantActive ? $id : null,
        ]);
        $lineName = $item['name'] . ', ' . $item['size'];
        ?>
                <article class="cart-item" aria-labelledby="cart-name-<?= $id ?>">
                    <div class="product-image">
                        <?php if ($productActive): ?><a class="cart-image-link" href="<?= View::escape($link) ?>" aria-label="<?= View::escape($lineName) ?>"><?php endif; ?>
                <?php $image = $item['image_url']; $imageName = $item['name']; require dirname(__DIR__) . '/partials/image.php'; ?>
                        <?php if ($productActive): ?></a><?php endif; ?>
                    </div>
                    <div class="cart-item-content">
                        <h3 id="cart-name-<?= $id ?>">
                            <?php if ($productActive): ?><a href="<?= View::escape($link) ?>"><?= View::escape($item['name']) ?></a>
                            <?php else: ?><?= View::escape($item['name']) ?><?php endif; ?>
                        </h3>
                        <p><?= View::escape($item['size']) ?> · <?= Money::cedis(Money::pesewas($item['price'])) ?> each</p>
                        <?php if ($item['price_changed']): ?>
                            <p class="cart-line-notice">The unit price changed since you added this item. The subtotal uses the current price.</p>
                        <?php endif; ?>
                        <p id="stock-<?= $id ?>" class="<?= $item['available'] ? 'product-availability' : 'cart-line-notice' ?>">
                            <?php if ($max === 0): ?>Unavailable. Remove this item to continue.
                    <?php elseif ($quantity > $max): ?>Only <?= $max ?> available. Reduce the quantity to continue.
                    <?php elseif ($quantity === $max): ?><?= $max === 99 ? 'Cart limit reached (99 per pack).' : 'Stock limit reached (' . $max . ').' ?>
                            <?php else: ?>In stock<?php endif; ?>
                        </p>
                        <div class="cart-item-actions">
                            <?php if ($max > 0): ?>
                                <form action="/actions/cart_action.php" method="post" class="cart-controls" data-cart-quantity>
                                    <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                                    <input type="hidden" name="variant_id" value="<?= $id ?>">
                                    <input type="hidden" name="action" value="set">
                                    <div>
                                        <label for="quantity-<?= $id ?>">Quantity <span class="sr-only">for <?= View::escape($lineName) ?></span></label>
                                        <div class="quantity-controls">
                                            <button type="button" class="secondary" data-cart-step="-1" aria-label="Decrease quantity of <?= View::escape($lineName) ?>" hidden>−</button>
                                            <input id="quantity-<?= $id ?>" name="quantity" type="number" min="1" max="<?= $max ?>" value="<?= $quantity ?>" required aria-describedby="stock-<?= $id ?>">
                                            <button type="button" class="secondary" data-cart-step="1" aria-label="Increase quantity of <?= View::escape($lineName) ?>" hidden>+</button>
                                        </div>
                                    </div>
                                    <button class="button secondary" type="submit">Update</button>
                                </form>
                            <?php else: ?>
                                <p>Quantity: <?= $quantity ?></p>
                            <?php endif; ?>
                            <form method="post" action="/actions/cart_action.php">
                                <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                                <input type="hidden" name="variant_id" value="<?= $id ?>">
                                <input type="hidden" name="action" value="remove">
                                <button class="cart-text-button" type="submit" aria-label="Remove <?= View::escape($lineName) ?>">Remove</button>
                            </form>
                        </div>
                    </div>
                    <p class="cart-line-total"><span>Item subtotal</span><strong><?= Money::cedis($item['line_total']) ?></strong></p>
                </article>
            <?php endforeach; ?>
            <details class="cart-clear">
                <summary>Clear cart</summary>
                <form method="post" action="/actions/cart_action.php">
                    <p>Remove all <?= $itemCount ?> <?= $itemLabel ?> from your cart?</p>
                    <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                    <input type="hidden" name="action" value="clear">
                    <button class="danger" type="submit">Remove all items</button>
                </form>
            </details>
        </section>

        <aside class="cart-summary" aria-labelledby="cart-summary-title">
            <h2 id="cart-summary-title">Order summary</h2>
            <dl>
                <div>
                    <dt>Items</dt>
                    <dd><?= $itemCount ?></dd>
                </div>
                <div>
                    <dt>Products subtotal</dt>
                    <dd><?= Money::cedis($subtotal) ?></dd>
                </div>
                <?php if (!$deliveryAvailable): ?>
                    <div>
                        <dt>Delivery</dt>
                        <dd>Currently unavailable</dd>
                    </div>
                <?php endif; ?>
                <?php if ($pickupAvailable): ?>
                    <div>
                        <dt>Pickup</dt>
                        <dd>Free</dd>
                    </div>
                <?php endif; ?>
            </dl>
            <?php if ($deliveryAvailable): ?>
                <p class="muted">Choose your delivery location at checkout to see the exact fee.</p>
            <?php endif; ?>
            <?php if ($unavailable || !$subtotalValid): ?>
                <p class="cart-line-notice"><?= $unavailable ? 'Update or remove unavailable items before checkout.' : 'Reduce your cart subtotal before checkout.' ?></p>
                <button type="button" disabled>Proceed to checkout</button>
            <?php else: ?><a class="button" href="/checkout">Proceed to checkout</a><?php endif; ?>
            <?php if ($paymentChannels): ?>
                <p class="muted">Paystack checkout supports <?= View::escape(implode(' and ', array_map(static fn(string $channel): string => $channel === 'card' ? 'cards' : 'Mobile Money', $paymentChannels))) ?>.</p>
            <?php else: ?>
                <p class="muted">Online payments are currently unavailable.</p>
            <?php endif; ?>
            <a href="/contact">Get help with your order</a>
        </aside>
    </div>
<?php endif; ?>
