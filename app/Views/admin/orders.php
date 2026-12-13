<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the orders view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 60% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display searchable orders with status filters and links to each order.
 use App\Core\{CatalogueUrl, Money, View};
use App\Controllers\AdminController;
?>
<h1>Orders</h1>
<form method="get" action="/actions/admin_orders_action.php" class="admin-filters">
    <div>
        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">All statuses</option>
            <?php foreach (AdminController::ORDER_STATUSES as $option): ?>
                <option <?= $status === $option ? 'selected' : '' ?> value="<?= $option ?>"><?= View::escape(
    str_replace('_', ' ', $option),
) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="q">Reference or email</label>
        <input id="q" name="q" value="<?= View::escape($search) ?>" maxlength="254">
    </div>
    <button>Filter orders</button>
</form>
<?php if (!$listing['rows']): ?>
    <p class="empty-state">No matching orders.</p>
<?php else: ?>
    <div class="table-scroll" role="region" tabindex="0" aria-label="Orders table">
        <table>
            <caption><?= (int) $listing['count'] ?> matching orders</caption>
            <thead>
                <tr>
                    <th scope="col">Reference</th>
                    <th scope="col">Customer</th>
                    <th scope="col">Total</th>
                    <th scope="col">Fulfilment</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($listing['rows'] as $order): ?>
                    <tr>
                        <td><a href="/admin/order?id=<?= (int) $order['id'] ?>"><?= View::escape(
    $order['order_reference'],
) ?></a></td>
                        <td><?= View::escape($order['customer_name']) ?></td>
                        <td class="admin-activity-amount"><?= Money::format($order['total_amount']) ?></td>
                        <td><?= View::escape(ucfirst($order['fulfilment_method'])) ?></td>
                        <td><span class="admin-activity-status" data-status="<?= View::escape(
                            $order['status'],
                        ) ?>"><?= View::escape(ucfirst(str_replace('_', ' ', $order['status']))) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php if ($listing['lastPage'] > 1): ?>
    <?php
    $query = ['status' => $status, 'q' => $search];
    $page = $listing['page'];
    ?>
    <nav aria-label="Order pages" class="admin-pagination">
        <?php if ($page > 1): ?>
            <a rel="prev" href="<?= View::escape(
                CatalogueUrl::listing('/admin/orders', $query + ['page' => $page - 1]),
            ) ?>">Previous</a>
        <?php endif; ?>
        <span>Page <?= $page ?> of <?= $listing['lastPage'] ?></span>
        <?php if ($page < $listing['lastPage']): ?>
            <a rel="next" href="<?= View::escape(
                CatalogueUrl::listing('/admin/orders', $query + ['page' => $page + 1]),
            ) ?>">Next</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
