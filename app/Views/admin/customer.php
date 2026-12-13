<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the customer view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display one customer's contact details and order history.
 use App\Core\{Money, View}; ?>
<div class="admin-page-heading">
    <h1><?= View::escape($customer['first_name'] . ' ' . $customer['last_name']) ?></h1>
    <div class="admin-button-group">
        <a class="button secondary" href="/admin/customers">Back to customers</a>
    </div>
</div>
<div class="admin-card">
    <dl class="admin-key-values">
        <div><dt>Email</dt><dd><?= View::escape($customer['email']) ?></dd></div>
        <?php if ($customer['phone']): ?>
            <div><dt>Phone</dt><dd><?= View::escape($customer['phone']) ?></dd></div>
        <?php endif; ?>
        <div><dt>Registered</dt><dd><?= View::escape(substr($customer['created_at'], 0, 10)) ?></dd></div>
    </dl>
</div>
<section class="admin-section" aria-labelledby="customer-order-title">
    <h2 id="customer-order-title">Order history</h2>
    <?php if (!$history['orders']): ?>
        <p class="empty-state">No orders for this customer.</p>
    <?php else: ?>
        <div class="admin-activity">
            <table aria-labelledby="customer-order-title">
                <thead>
                    <tr><th scope="col">Order</th><th scope="col" class="admin-activity-amount">Total</th><th scope="col">Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($history['orders'] as $order): ?>
                        <tr>
                            <th scope="row"><a href="/admin/orders?q=<?= rawurlencode(
                                $order['order_reference'],
                            ) ?>"><?= View::escape($order['order_reference']) ?></a></th>
                            <td class="admin-activity-amount"><?= Money::format($order['total_amount']) ?></td>
                            <td><span class="admin-activity-status" data-status="<?= View::escape(
                                $order['status'],
                            ) ?>"><?= View::escape(ucfirst(str_replace('_', ' ', $order['status']))) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($history['last'] > 1): ?>
        <nav class="admin-pagination" aria-label="Order history pages">
            <?php if ($history['page'] > 1): ?><a href="?page=<?= $history['page'] - 1 ?>">Previous</a><?php endif; ?>
            <span>Page <?= $history['page'] ?> of <?= $history['last'] ?></span>
            <?php if ($history['page'] < $history['last']): ?><a href="?page=<?= $history['page'] +
    1 ?>">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
