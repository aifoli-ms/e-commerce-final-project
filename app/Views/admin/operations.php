<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the operations view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 60% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display searchable payment or customer records with page navigation.
 use App\Core\{Money, View};
$labels=['payments'=>'Payments','customers'=>'Customers'];
$headings = match ($type) {
    'customers' => ['Customer', 'Email', 'Orders'],
    'payments' => ['Order and payment', 'Amount and status'],
};
$path='/admin/'.$type;
?>
<h1><?= $labels[$type] ?></h1>
<form method="get" class="admin-filters" action="<?= \App\Core\View::escape(\App\Core\ActionUrl::path($path)) ?>">
    <div>
        <label for="admin-search"><?= $type==='payments' ? 'Order or payment reference' : 'Name or email' ?></label>
        <input id="admin-search" name="q" type="search" maxlength="254" value="<?= View::escape($search) ?>">
    </div>
    <button>Search</button>
</form>
<?php if (!$rows): ?>
    <p class="empty-state">No records found.</p>
<?php else: ?>
    <div class="table-scroll" tabindex="0" role="region" aria-label="<?= $labels[$type] ?>">
        <table>
            <thead>
                <tr>
                    <?php foreach ($headings as $heading): ?>
                        <th scope="col"><?= View::escape($heading) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php if ($type==='customers'): ?>
                            <td><a href="/admin/customers/<?= (int)$row['id'] ?>"><?= View::escape($row['first_name'].' '.$row['last_name']) ?></a></td>
                            <td><?= View::escape($row['email']) ?></td>
                            <td><?= (int)$row['order_count'] ?> orders</td>
                        <?php else: ?>
                            <?php $paymentStatus = $row['status']; ?>
                            <td>
                                <a href="/admin/orders/<?= (int) $row['order_id'] ?>"><?= View::escape($row['order_reference']) ?></a>
                                <span class="admin-activity-reference"><?= View::escape($row['transaction_reference']) ?></span>
                            </td>
                            <td>
                                <strong><?= Money::format($row['amount']) ?></strong>
                                <span class="admin-activity-status" data-status="<?= View::escape($paymentStatus) ?>"><?= View::escape(ucfirst($paymentStatus)) ?></span>
                                <?php if (!empty($row['reconciliation_reason'])): ?>
                                    <p><?= View::escape(str_replace('_',' ',$row['reconciliation_reason'])) ?></p>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php if ($page > 1 || $more): ?>
    <nav class="admin-pagination" aria-label="Results pages">
        <?php if ($page > 1): ?><a href="<?= $path ?>?q=<?= rawurlencode($search) ?>&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
        <span>Page <?= $page ?></span>
        <?php if ($more): ?><a href="<?= $path ?>?q=<?= rawurlencode($search) ?>&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
