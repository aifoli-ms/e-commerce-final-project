<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the edit view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display the fields needed to create or edit the selected type of store record.
 use App\Core\{Session, View};
use App\Controllers\AdminController;
$record ??= [];
$details = json_decode($record['storefront_details'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
$value = fn($key) => View::escape((string) ($record[$key] ?? ''));
?>
<p class="eyebrow">Catalogue management</p>
<h1><?= $record ? 'Edit' : 'Create' ?> <?= $kind === 'variant' ? 'size' : $kind ?></h1>
<?php if ($kind === 'product' || $kind === 'variant'): ?>
    <p>Disable unavailable records to preserve purchase history. Existing orders keep their original details.</p>
<?php endif; ?>
<div class="admin-editor">
<form action="/actions/admin_save_action.php" method="post" <?= $kind === 'product'
    ? 'enctype="multipart/form-data"'
    : '' ?> class="stack-form admin-card">
    <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
    <input type="hidden" name="kind" value="<?= $kind ?>">
    <?php if ($record): ?>
        <input type="hidden" name="id" value="<?= (int) $record['id'] ?>">
        <input type="hidden" name="version" value="<?= AdminController::version($record) ?>">
    <?php endif; ?>
    <?php if ($kind === 'category' || $kind === 'product'): ?>
        <label for="name">Name</label>
        <input id="name" name="name" value="<?= $value('name') ?>" maxlength="<?= $kind === 'category'
    ? 120
    : 180 ?>" required>
        <label for="description">Description</label><textarea id="description" name="description" rows="6" maxlength="60000"><?= $value(
            'description',
        ) ?></textarea>
    <?php endif; ?>
    <?php if ($kind === 'product'): ?>
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id" required>
            <option value="">Choose a category</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= (int) $category['id'] ?>" <?= (int) ($record['category_id'] ?? 0) ===
(int) $category['id']
    ? 'selected'
    : '' ?>><?= View::escape($category['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="image_url">Approved local image path (optional)</label>
        <input id="image_url" name="image_url" value="<?= $value(
            'image_url',
        ) ?>" maxlength="2048" aria-describedby="image-help">
        <p id="image-help">Use an existing image under /assets/images/. Leave empty for a placeholder.</p>
        <?php if (!empty($record['image_url'])): ?><img class="admin-product-preview" src="<?= $value(
    'image_url',
) ?>" alt="Current product image"><?php endif; ?>
        <label for="product-image">Upload an approved image</label>
        <input id="product-image" name="product_image" type="file" accept="image/jpeg,image/png,image/webp">
        <p>JPEG, PNG or WebP, up to 5 MB.</p>
        <input type="hidden" name="featured_present" value="1">
        <label class="checkbox-label">
            <input type="checkbox" name="featured" value="1" <?= !empty($details['featured'])
                ? 'checked'
                : '' ?>> Feature on the homepage</label>
        <?php foreach (AdminController::PRODUCT_DETAILS as $key => $label): ?>
            <label for="product-<?= $key ?>"><?= View::escape($label) ?></label>
            <?php if ($key === 'slug'): ?>
                <input id="product-slug" name="slug" maxlength="120" value="<?= View::escape($details[$key] ?? '') ?>">
            <?php else: ?><textarea id="product-<?= $key ?>" name="<?= $key ?>" maxlength="4000" rows="3"><?= View::escape(
    $details[$key] ?? '',
) ?></textarea><?php endif; ?>
        <?php endforeach; ?>
    <?php elseif ($kind === 'variant'): ?>
        <?php if ($record): ?>
            <p>Product #<?= (int) $record['product_id'] ?>. Existing sizes cannot be moved to another product.</p>
        <?php else: ?>
            <label for="product_id">Product</label>
            <select id="product_id" name="product_id" required>
                <option value="">Choose a product</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?= (int) $product['id'] ?>" <?= (string) $product['id'] === $selectedProduct
    ? 'selected'
    : '' ?>><?= View::escape($product['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <label for="sku">SKU</label>
        <input id="sku" name="sku" value="<?= $value('sku') ?>" maxlength="80" required>
        <label for="size">Size</label>
        <input id="size" name="size" value="<?= $value('size') ?>" maxlength="100" required>
        <label for="price">Price (GHS)</label>
        <input id="price" name="price" inputmode="decimal" value="<?= $value('price') ?>" required>
        <label for="stock_quantity">Stock quantity</label>
        <input id="stock_quantity" name="stock_quantity" type="number" min="0" max="4294967295" step="1" value="<?= $value(
            'stock_quantity',
        ) ?>" <?= $record ? 'readonly' : '' ?> required>
        <?php if ($record): ?>
            <p>Use the <a href="/admin/inventory">inventory page</a> to record stock corrections.</p>
        <?php endif; ?>
        <label for="low_stock_threshold">Low-stock threshold</label>
        <input id="low_stock_threshold" name="low_stock_threshold" type="number" min="0" max="4294967295" step="1" value="<?= (int) ($record[
            'low_stock_threshold'
        ] ?? 5) ?>" required>
    <?php elseif ($kind === 'zone'): ?>
        <label for="zone_name">Zone name</label>
        <input id="zone_name" name="zone_name" value="<?= $value('zone_name') ?>" maxlength="150" <?= !empty(
    $record['zone_number']
)
    ? 'readonly'
    : '' ?> required>
        <label for="delivery_fee">Delivery fee (GHS)</label>
        <input id="delivery_fee" name="delivery_fee" inputmode="decimal" value="<?= $value('delivery_fee') ?>" required>
    <?php elseif ($kind === 'location'): ?>
        <label for="name">Location name</label>
        <input id="name" name="name" value="<?= $value('name') ?>" maxlength="150" required>
        <label for="zone_id">Delivery zone</label>
        <select name="zone_id" id="zone_id" required>
            <option value="">Choose a zone</option>
            <?php foreach ($numberedZones as $zone): ?>
                <option value="<?= (int) $zone['id'] ?>" <?= (int) ($record['zone_id'] ?? 0) === (int) $zone['id']
    ? 'selected'
    : '' ?>><?= View::escape($zone['zone_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="checkbox-label">
            <input type="checkbox" name="national_estimate" value="1" <?= !empty($record['estimate_days_max'])
                ? 'checked'
                : '' ?>> Display 2–3 working days for Rest of Ghana</label>
    <?php endif; ?>
    <?php if ($kind !== 'category'): ?>
        <label class="checkbox-label">
            <input type="checkbox" name="is_active" value="1" <?= !$record || $record['is_active']
                ? 'checked'
                : '' ?>> Active</label>
    <?php endif; ?>
    <div class="admin-button-group admin-controls">
        <button type="submit">Save <?= $kind === 'variant' ? 'size' : $kind ?></button>
        <a class="button secondary" href="/admin/records?kind=<?= $kind ?>">Cancel</a>
    </div>
</form>
<?php if ($kind === 'category' && $record): ?>
    <section class="admin-card">
        <h2>Delete unused category</h2>
        <p>Categories containing products cannot be deleted.</p>
        <form action="/actions/admin_delete_category_action.php" method="post" class="stack-form">
            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
            <input type="hidden" name="id" value="<?= (int) $record['id'] ?>">
            <input type="hidden" name="version" value="<?= AdminController::version($record) ?>">
            <label class="checkbox-label">
                <input type="checkbox" name="confirm" value="delete" required> Delete this unused category</label>
            <button class="danger" type="submit">Delete category</button>
        </form>
    </section>
<?php endif; ?>
<?php if ($kind === 'location' && $record): ?>
    <section class="admin-card">
        <h2>Delete delivery location</h2>
        <p>Delete <?= View::escape($record['name']) ?> from delivery. Previous orders keep their delivery details.</p>
        <form action="/actions/admin_delete_location_action.php" method="post" class="stack-form">
            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
            <input type="hidden" name="id" value="<?= (int) $record['id'] ?>">
            <input type="hidden" name="version" value="<?= AdminController::version($record) ?>">
            <label class="checkbox-label"><input type="checkbox" name="confirm" value="delete" required> Permanently delete this location</label>
            <button class="danger" type="submit">Delete location</button>
        </form>
    </section>
<?php endif; ?>
</div>
