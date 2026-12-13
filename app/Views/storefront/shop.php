<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the shop view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 60% of this storefront view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display the product listing with category links, filters, sorting, and page navigation.

use App\Core\{CatalogueUrl, View};
$activeFilters = array_filter(array_intersect_key($filters, array_flip(['q', 'size', 'min', 'max', 'stock'])), static fn(string $value): bool => $value !== '');
$labels = ['min' => 'Minimum GH₵', 'max' => 'Maximum GH₵', 'size' => 'Pack', 'q' => 'Search'];
$catalogueEmpty = !$categories;
?>
<script src="/assets/js/catalogue.js" defer></script>
<section class="shop-intro">
    <?php if ($selected): ?>
        <p class="shop-parent"><a href="/shop">Shop All</a></p>
    <?php endif; ?>
    <h1><?= View::escape($listingTitle) ?></h1>
    <?php if (!empty($selected['description'])): ?>
        <p><?= View::escape($selected['description']) ?></p>
    <?php endif; ?>
</section>

<div class="catalogue-toolbar">
    <details class="catalogue-filter-panel"<?= $openCatalogueSearch ? ' open' : '' ?>>
        <summary>Filter<?= $activeFilters ? ' (' . count($activeFilters) . ')' : '' ?><span class="filter-icon" aria-hidden="true"></span></summary>
        <div class="catalogue-filter-content">
            <nav class="filters catalogue-categories" aria-label="Product categories">
                <a href="<?= View::escape(CatalogueUrl::listing('/shop', $filters)) ?>" <?= !$selected ? 'aria-current="page"' : '' ?>>All products <span>(<?= array_sum(array_column($categories, 'product_count')) ?>)</span></a>
                <?php foreach ($categories as $category): ?>
                    <a href="<?= View::escape(CatalogueUrl::listing('/category/' . $category['slug'], $filters)) ?>" <?= $selected && $selected['id'] === $category['id'] ? 'aria-current="page"' : '' ?>>
                    <?= View::escape($category['label']) ?> <span>(<?= (int) $category['product_count'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <form method="get" action="/actions/catalogue_action.php" class="catalogue-filter-form">
        <?php if ($selected): ?>
            <input type="hidden" name="category" value="<?= View::escape($selected['slug']) ?>">
        <?php endif; ?>
                <?php foreach (array_intersect_key($listingQuery, array_flip(['sort', 'category'])) as $key => $value): ?>
                    <?php if ($value !== ''): ?>
                        <input type="hidden" name="<?= View::escape($key) ?>" value="<?= View::escape($value) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <label class="catalogue-search-field" for="product-search">Search products
                    <input id="product-search" name="q" type="search" maxlength="100" value="<?= View::escape($filters['q']) ?>">
                </label>
                <label>Min price (GH₵)<input type="number" name="min" min="0" max="9999999999.99" step="0.01" value="<?= View::escape($filters['min']) ?>">
                </label>
                <label>Max price (GH₵)<input type="number" name="max" min="0" max="9999999999.99" step="0.01" value="<?= View::escape($filters['max']) ?>">
                </label>
                <label>Size or weight
                    <select name="size">
                        <option value="">Any size</option>
                        <?php if ($filters['size'] !== '' && !in_array($filters['size'], $sizes, true)): ?>
                            <option value="<?= View::escape($filters['size']) ?>" selected><?= View::escape($filters['size']) ?></option>
                        <?php endif; ?>
                        <?php foreach ($sizes as $size): ?>
                            <option value="<?= View::escape($size) ?>" <?= $size === $filters['size'] ? 'selected' : '' ?>><?= View::escape($size) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Availability
                    <select name="stock">
                        <?php foreach (['' => 'Any availability', 'in' => 'In stock', 'out' => 'Unavailable'] as $value => $label): ?>
                            <option value="<?= $value ?>" <?= $filters['stock'] === $value ? 'selected' : '' ?>><?= View::escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit">Apply filters</button>
            </form>
        </div>
    </details>
    <p class="catalogue-count"><?= (int) $total ?> <?= $total === 1 ? 'product' : 'products' ?><?= $filters['q'] !== '' ? ' matching “' . View::escape($filters['q']) . '”' : '' ?></p>
    <form class="catalogue-sort" method="get" action="/actions/catalogue_action.php">
        <?php if ($selected): ?>
            <input type="hidden" name="category" value="<?= View::escape($selected['slug']) ?>">
        <?php endif; ?>
        <?php foreach (array_diff_key($listingQuery, ['sort' => '']) as $key => $value): ?>
            <?php if ($value !== ''): ?>
                <input type="hidden" name="<?= View::escape($key) ?>" value="<?= View::escape($value) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
        <label for="sort">Sort by</label>
        <div>
            <select id="sort" name="sort">
                <?php foreach ($sorts as $value => $label): ?>
                    <option value="<?= View::escape($value) ?>" <?= $filters['sort'] === $value ? 'selected' : '' ?>><?= View::escape($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="secondary catalogue-sort-submit" type="submit">Sort</button>
        </div>
    </form>
</div>
<?php if ($activeFilters || $selected): ?>
    <nav class="active-filters" aria-label="Active filters">
        <?php if ($selected): ?>
            <a class="filter-chip" href="<?= View::escape(CatalogueUrl::listing('/shop', $filters)) ?>">
                <span>Remove <?= View::escape($selected['label']) ?> category</span>
                <span class="filter-chip-dismiss" aria-hidden="true">×</span>
            </a>
        <?php endif; ?>
        <?php foreach ($activeFilters as $key => $value): ?>
            <?php $filterLabel = $key === 'stock' ? ($value === 'in' ? 'In stock' : 'Unavailable') : $labels[$key] . ' ' . $value; ?>
            <a class="filter-chip" href="<?= View::escape(CatalogueUrl::listing($listingPath, array_diff_key($listingQuery, [$key => '']))) ?>">
                <?php if ($key === 'q'): ?>
                    <span>Clear search</span>
                <?php else: ?>
                    <span><span class="sr-only">Remove </span><?= View::escape($filterLabel) ?></span>
                <?php endif; ?>
                <span class="filter-chip-dismiss" aria-hidden="true">×</span>
            </a>
        <?php endforeach; ?>
        <a class="filter-clear" href="/shop">Clear all filters</a>
    </nav>
<?php endif; ?>

<?php require dirname(__DIR__) . '/partials/products.php'; ?>
<?php if ($lastPage > 1): ?>
    <nav class="catalogue-pagination" aria-label="Catalogue pages">
        <?php if ($page > 1): ?><a class="button secondary" rel="prev" href="<?= View::escape(CatalogueUrl::listing($listingPath, $listingQuery + ['page' => $page - 1 > 1 ? $page - 1 : null])) ?>">Previous</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $lastPage ?></span>
        <?php if ($page < $lastPage): ?><a class="button secondary" rel="next" href="<?= View::escape(CatalogueUrl::listing($listingPath, $listingQuery + ['page' => $page + 1])) ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
