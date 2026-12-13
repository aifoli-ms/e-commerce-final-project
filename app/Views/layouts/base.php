<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the base view, helping structure the
 *   form inputs, accessibility attributes, and validation feedback.
 *
 * My contribution:
 * - I built the remaining 65% of this layouts view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Wrap storefront pages with the shared document head, navigation, notices, and footer.

use App\Core\{Environment, View, Session};
$navCategories = $navigationCategories ?? (!empty($homePage) ? $categories : []);
$currentPath = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$shopCurrent = !empty($cataloguePage) || !empty($productPage);
$cartCount = (int) ($_SESSION['cart_count'] ?? 0);
$storeAnnouncement = Environment::get('STOREFRONT_ANNOUNCEMENT');
$publishedContent = \App\Models\StorefrontContent::published();
$storeAnnouncement = $publishedContent['business']['announcement'] ?? $storeAnnouncement;
$storeConfig = require dirname(__DIR__, 3) . '/config/app.php';
$footerPaymentChannels = \App\Services\PaymentSettings::ready($storeConfig)
    ? \App\Services\PaymentSettings::load($storeConfig)['channels']
    : [];
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= View::escape($title ?? 'Delish by Harness') ?></title>
        <?php if (!empty($metaDescription)): ?>
            <meta name="description" content="<?= View::escape($metaDescription) ?>">
        <?php endif; ?>
        <?php if (!empty($canonical)): ?>
            <link rel="canonical" href="<?= View::escape($canonical) ?>">
        <?php endif; ?>
        <link rel="stylesheet" href="/assets/css/app.css">
<script src="/assets/js/cart.js" defer></script>
<script src="/assets/js/navigation.js" defer></script>
    </head>
    <body>
        <a class="skip-link" href="#main">Skip to content</a>
        <header class="site-header<?= !empty($checkoutPage) ? ' checkout-header' : '' ?>">
            <?php if (empty($checkoutPage)): ?>
                <nav class="shop-navigation desktop-navigation" aria-label="Main navigation">
                    <a href="/shop" <?= $currentPath === '/shop'
                        ? 'aria-current="page"'
                        : ($shopCurrent
                            ? 'aria-current="true"'
                            : '') ?>>Shop</a>
                </nav>
                <details class="mobile-navigation" data-menu-disclosure>
                    <summary><span class="menu-icon" aria-hidden="true"></span><span class="sr-only">Menu</span></summary>
                    <nav aria-label="Main navigation">
            <?php require dirname(__DIR__) . '/partials/navigation.php'; ?>
                        <a href="/contact" <?= $currentPath === '/contact'
                            ? 'aria-current="page"'
                            : '' ?>>Contact us</a>
                    </nav>
                </details>
            <?php else: ?><a class="text-link" href="/cart">Return to cart</a><?php endif; ?>
            <a class="brand" href="/">Delish <span>by Harness</span></a>
            <?php if (empty($checkoutPage)): ?>
                <div class="header-actions">
                    <a href="/shop?search=1#product-search" aria-label="Search products"><span class="search-icon" aria-hidden="true"></span></a>
                    <a href="/account" aria-label="Customer account"><span class="account-icon" aria-hidden="true"></span></a>
                    <a href="/cart" aria-label="Cart (<?= $cartCount ?> <?= $cartCount === 1
     ? 'item'
     : 'items' ?>)"><span class="cart-icon" aria-hidden="true"></span><span aria-hidden="true"><?= $cartCount ?></span></a>
                </div>
            <?php endif; ?>
        </header>
        <?php if ($storeAnnouncement !== '' && empty($checkoutPage)): ?>
            <p class="announcement"><?= View::escape($storeAnnouncement) ?></p>
        <?php endif; ?>
        <main id="main" tabindex="-1"<?= !empty($checkoutPage)
            ? ' class="checkout-main"'
            : (!empty($cataloguePage)
                ? ' class="catalogue-main"'
                : (!empty($productPage)
                    ? ' class="product-main"'
                    : '')) ?>>
            <?php if ($notice = Session::notice()): ?>
                <?php if ($notice === 'Added to your cart.'): ?>
                    <p class="status-notice" role="status" id="cart-added-fallback"><?= View::escape($notice) ?></p>
                    <dialog class="cart-added-dialog" id="cart-added-dialog" aria-labelledby="cart-added-title" aria-describedby="cart-added-count">
                        <form method="dialog" class="cart-added-close">
                            <button type="submit" aria-label="Close cart confirmation" autofocus>×</button>
                        </form>
                        <div class="cart-added-heading">
            <span class="cart-added-check" aria-hidden="true"></span>
                            <h2 id="cart-added-title"><?= View::escape($notice) ?></h2>
                            <p id="cart-added-count"><?= $cartCount ?> <?= $cartCount === 1
     ? 'item'
     : 'items' ?> in your cart</p>
                        </div>
                        <div class="cart-added-actions">
                            <?php if (
                                $currentPath !== '/cart'
                            ): ?><a class="button" href="/cart">View cart</a><?php endif; ?>
                            <form method="dialog">
                                <button type="submit" class="secondary"><?= $currentPath === '/cart'
                                    ? 'Back to cart'
                                    : 'Continue shopping' ?></button>
                            </form>
                        </div>
                    </dialog>
                <?php else: ?>
                    <p class="status-notice" role="status"><?= View::escape($notice) ?></p>
                <?php endif; ?>
            <?php endif; ?>
<?= $content ?></main>
        <?php require dirname(__DIR__) . '/partials/footer.php'; ?>
    </body>
</html>
