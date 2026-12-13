<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a simple navigation bar section listing categories, account links, and cart count.
 *
 * My contribution:
 * - I wrote this navigation section following the semester lab
 *   header layout for Delish by Harness.
 */
// Display storefront navigation, product categories, and the account and cart links.
 use App\Core\View;
$navigationLinks = ['/' => 'Home', '/shop' => 'Shop all'];
foreach ($navCategories as $navCategory) {
    $href = isset($navCategory['slug'])
        ? '/category/' . $navCategory['slug']
        : '/shop?category=' . (int) $navCategory['id'];
    $navigationLinks[$href] = $navCategory['label'];
}
$navigationLinks['/about'] = 'About us';
?>
<?php foreach ($navigationLinks as $href => $label): ?>
    <a href="<?= View::escape($href) ?>" <?= $currentPath === $href ? 'aria-current="page"' : '' ?>><?= View::escape(
    $label,
) ?></a>
<?php endforeach; ?>
