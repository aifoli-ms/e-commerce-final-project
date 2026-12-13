<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the inventory log view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display either stock movements or payment stock reservations.

use App\Core\{CatalogueUrl, View};
use App\Models\InventoryRepository;

$path = $holds ? '/admin/inventory/reservations' : '/admin/inventory/history';
$hasNext = count($rows) > InventoryRepository::LOG_PAGE_SIZE;
?>
<div class="admin-page-heading">
    <h1><?= $holds ? 'Payment reservations' : 'Stock movement history' ?></h1>
    <div class="admin-button-group">
        <a class="button secondary" href="/admin/inventory">Back to inventory</a>
    </div>
</div>
<?php if ($holds): ?>
    <p>Open reservations are listed by earliest expiry. Expired holds stay in place until the payment is reconciled.</p>
<?php endif; ?>
<?php if (!$rows): ?>
    <p class="empty-state"><?= $holds ? 'No open reservations.' : 'No stock movements recorded.' ?></p>
<?php else: ?>
    <div class="table-scroll" tabindex="0" role="region" aria-label="<?= $holds ? 'Payment reservations' : 'Stock movements' ?>">
        <table>
            <thead>
                <tr>
                    <?php foreach ($holds ? ['SKU','Order','Payment reference','Quantity','Expires (UTC)','Status'] : ['Product','Date (UTC)','Change','Before','After','Reason','Recorded by'] as $heading): ?>
                        <th scope="col"><?= $heading ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($rows, 0, InventoryRepository::LOG_PAGE_SIZE) as $row): ?>
                    <tr>
                        <?php if ($holds): ?>
                            <td><?= View::escape($row['sku']) ?></td>
                            <td><a href="/admin/orders/<?= (int)$row['order_id'] ?>"><?= View::escape($row['order_reference']) ?></a></td>
                            <td><?= View::escape($row['transaction_reference']) ?></td>
                            <td><?= (int)$row['quantity'] ?></td>
                            <td><?= View::escape($row['expires_at']) ?></td>
                            <td><?= $row['expired'] ? 'Awaiting reconciliation' : 'Reserved' ?></td>
                        <?php else: ?>
                            <td><?= View::escape($row['name'].' · '.$row['sku']) ?></td>
                            <td><?= View::escape($row['created_at']) ?></td>
                            <td><?= (int)$row['after_quantity']-(int)$row['before_quantity'] ?></td>
                            <td><?= (int)$row['before_quantity'] ?></td>
                            <td><?= (int)$row['after_quantity'] ?></td>
                            <td><?= View::escape($row['reason']) ?><?php if ($row['order_id']): ?> · <a href="/admin/orders/<?= (int)$row['order_id'] ?>"><?= View::escape($row['order_reference']) ?></a><?php endif; ?>
                            </td>
                            <td><?= View::escape($row['actor'] ?? 'Payment verification') ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php if ($page > 1 || $hasNext): ?>
    <nav class="admin-pagination" aria-label="<?= $holds ? 'Reservation pages' : 'Stock movement pages' ?>">
        <?php if ($page > 1): ?>
            <a rel="prev" href="<?= View::escape(CatalogueUrl::listing($path, ['variant' => $variant, 'page' => $page - 1])) ?>">Previous</a>
        <?php endif; ?>
        <span>Page <?= $page ?></span>
        <?php if ($hasNext): ?>
            <a rel="next" href="<?= View::escape(CatalogueUrl::listing($path, ['variant' => $variant, 'page' => $page + 1])) ?>">Next</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
