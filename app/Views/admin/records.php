<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the records view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display management records with the appropriate search, filters, and editing controls.
 use App\Core\{CatalogueUrl, Session, View, Money};
$labels=['category'=>'Categories','product'=>'Products','variant'=>'Inventory','zone'=>'Delivery zones','location'=>'Delivery locations'];
$isInventory = $kind === 'variant';
$page = $listing['page'];
$lastPage = $listing['lastPage'];
$url = match ($kind) {
    'location' => '/admin/delivery-locations',
    'product' => '/admin/products',
    'variant' => '/admin/inventory',
    default => '/admin/records',
};
$query=['kind'=>$url === '/admin/records' ? $kind : null,'q'=>$options['search'],'category'=>$options['category'],'availability'=>$options['availability'],'product'=>$options['product']];
?>
<div class="admin-page-heading">
    <h1><?= View::escape($labels[$kind]) ?></h1>
    <div class="admin-button-group">
        <?php if ($isInventory): ?>
            <a class="button secondary" href="/admin/inventory/history">Stock movement history</a>
            <a class="button secondary" href="/admin/inventory/reservations">Payment reservations</a>
        <?php elseif ($kind === 'zone'): ?>
            <a class="button secondary" href="/admin/delivery-locations">Manage delivery locations</a>
        <?php elseif ($kind === 'location'): ?>
            <a class="button secondary" href="/admin/delivery-zones">Manage zone fees</a>
        <?php endif; ?>
        <?php if ($kind !== 'zone' || !$numberedZones): ?>
            <a class="button" href="/admin/edit?kind=<?= $kind ?><?= $isInventory && $options['product'] ? '&amp;product=' . $options['product'] : '' ?>">Create <?= $isInventory ? 'size' : $kind ?></a>
        <?php endif; ?>
    </div>
</div>
<?php if ($kind==='location'): ?>
    <form class="admin-filters" method="get" action="/actions/admin_delivery_locations_action.php">
        <div>
            <label for="location-filter">Search locations</label>
            <input id="location-filter" name="q" type="search" value="<?= View::escape($options['search']) ?>">
        </div>
        <button>Search</button>
    </form>
<?php endif; ?>
<?php if (in_array($kind,['product','variant'],true)): ?>
    <form class="admin-filters admin-catalogue-filters" method="get" action="<?= \App\Core\View::escape(\App\Core\ActionUrl::path($url)) ?>" aria-label="<?= $isInventory ? 'Inventory filters' : 'Product filters' ?>">
        <div>
            <label for="record-search">Search</label>
            <input id="record-search" name="q" type="search" value="<?= View::escape($options['search']) ?>">
        </div>
        <div>
            <label for="record-category">Category</label>
            <select id="record-category" name="category">
                <option value="">All categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int)$category['id'] ?>" <?= (int)$category['id'] === $options['category'] ? 'selected' : '' ?>><?= View::escape($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($kind==='variant'): ?>
            <div>
                <label for="record-product">Product</label>
                <select id="record-product" name="product">
                    <option value="">All products</option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?= (int)$product['id'] ?>" <?= (int)$product['id'] === $options['product'] ? 'selected' : '' ?>><?= View::escape($product['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div>
            <label for="record-stock">Availability</label>
            <select id="record-stock" name="availability">
                <?php foreach (['' => 'All availability', 'active' => $isInventory ? 'Enabled' : 'Published', 'inactive' => $isInventory ? 'Disabled' : 'Unpublished', 'in' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock'] + ($isInventory ? ['discrepancy' => 'Stock discrepancy'] : []) as $key => $label): ?>
                    <option value="<?= $key ?>" <?= $key === $options['availability'] ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit">Apply filters</button>
    </form>
<?php endif; ?>
<?php if (!$listing['rows']): ?>
    <p class="empty-state">No records match.</p>
<?php else: ?>
    <div class="table-scroll" tabindex="0" role="region" aria-label="<?= View::escape($labels[$kind]) ?> table">
        <table>
            <caption>
                <?php if ($kind === 'location'): ?>
                    Locations <?= $listing['offset'] + 1 ?>–<?= $listing['offset'] + count($listing['rows']) ?> of <?= $listing['count'] ?>
                <?php else: ?>
                    <?= count($listing['rows']) ?> of <?= (int) $listing['count'] ?> records
                <?php endif; ?>
            </caption>
            <thead>
                <tr>
                    <th scope="col">Name or SKU</th>
                    <th scope="col">Details</th>
                    <th scope="col">Availability</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($listing['rows'] as $record): ?>
<?php $name = $record['name'] ?? $record['sku'] ?? $record['zone_name'];
$available = (bool)($record['is_sellable'] ?? $record['is_active'] ?? true);
$stock = (int)($record['stock'] ?? $record['available_quantity'] ?? 0); ?>
                    <tr>
                        <td><strong><?= View::escape($name) ?></strong></td>
                        <td>
                            <?php if ($kind==='variant'): ?><?= View::escape($record['product_name'] . ' · ' . $record['size']) ?> · <?= Money::format($record['price']) ?><br>
Physical <?= (int)$record['stock_quantity'] ?> · Reserved <?= (int)$record['reserved_quantity'] ?> · Available <?= $stock ?><br>
Last movement <?= View::escape($record['inventory_updated_at'] ?? 'Unrecorded') ?>
                                <?php if ($record['reserved_quantity'] > $record['stock_quantity']): ?><br><strong>Reserved stock exceeds physical stock.</strong><?php endif; ?>
                            <?php elseif ($kind==='zone'): ?><?= Money::format($record['delivery_fee']) ?>
                            <?php elseif ($kind==='location'): ?><?= View::escape($record['zone_name']) ?><?= $record['estimate_days_max'] ? ' · 2–3 working days' : '' ?><?php if (!$record['zone_active']): ?> · Zone disabled<?php endif; ?>
                            <?php elseif ($kind==='product'): ?><?= View::escape($record['category_name']) ?> · <?= (int)$record['variants'] ?> sizes · <?= $stock ?> units
<?php else: ?><?= View::escape($record['description'] ?? '') ?><?php endif; ?>
                        </td>
                        <?php
                        $availability = match (true) {
                            $kind === 'category' => 'Category',
                            !$available => 'Disabled',
                            !$isInventory && $kind !== 'product' => 'Active',
                            $stock === 0 => 'Out of stock',
                            $stock <= (int) ($record['low_stock_threshold'] ?? 5) => 'Low stock',
                            default => 'In stock',
                        };
                        ?>
                        <td><span class="admin-activity-status" data-status="<?= View::escape(str_replace(' ', '_', strtolower($availability))) ?>"><?= View::escape($availability) ?></span></td>
                        <td>
                            <?php $editUrl = '/admin/edit?kind=' . $kind . '&id=' . (int) $record['id']; ?>
                            <?php if ($kind === 'product'): ?>
                                <div class="admin-button-group">
                                    <a class="button" href="<?= View::escape($editUrl) ?>">
                                        Edit <span class="sr-only"><?= View::escape($name) ?></span>
                                    </a>
                                    <a class="button secondary" href="/admin/products/<?= (int) $record['id'] ?>/variants">
                                        Manage sizes <span class="sr-only">for <?= View::escape($name) ?></span>
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="admin-button-group">
                                    <a class="button secondary" href="<?= View::escape($editUrl) ?>">Edit <span class="sr-only"><?= View::escape($name) ?></span></a>
                                </div>
                            <?php endif; ?>
                            <?php if ($kind==='variant'): ?>
                                <a href="/admin/inventory/history?variant=<?= (int)$record['id'] ?>">Stock history</a>
                                <details>
                                    <summary>Adjust stock</summary>
                                    <form action="/actions/admin_inventory_adjustments_action.php" method="post" class="stack-form">
                                        <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                                        <input type="hidden" name="id" value="<?= (int)$record['id'] ?>">
                                        <label for="stock-<?= (int)$record['id'] ?>">Units to add or subtract</label>
                                        <input id="stock-<?= (int)$record['id'] ?>" name="change" type="number" step="1" required>
                                        <label for="reason-<?= (int)$record['id'] ?>">Reason</label>
                                        <input id="reason-<?= (int)$record['id'] ?>" name="reason" maxlength="300" required>
                                        <button>Save adjustment</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php if ($page > 1 || $lastPage > 1): ?>
    <nav aria-label="Records pagination" class="admin-pagination">
        <?php if ($page > 1): ?>
            <a href="<?= View::escape(CatalogueUrl::listing($url, $query + ['page' => $page - 1])) ?>">Previous</a>
        <?php endif; ?>
        <span>Page <?= $page ?><?= $kind === 'location' ? ' of ' . $lastPage : '' ?></span>
        <?php if ($page < $lastPage): ?>
            <a href="<?= View::escape(CatalogueUrl::listing($url, $query + ['page' => $page + 1])) ?>">Next</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
