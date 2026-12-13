<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the dashboard view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display store totals, sales information, and recent order activity.
 use App\Core\{CatalogueUrl, Money, View}; ?>
<div class="dashboard-overview">
    <section class="dashboard-hero" aria-labelledby="dashboard-title">
        <div class="dashboard-hero-heading">
            <h1 id="dashboard-title">Dashboard</h1>
            <p>Store totals</p>
        </div>
        <dl class="dashboard-totals">
            <?php foreach ([
                'orders' => 'Total orders',
                'paid' => 'Paid orders',
                'pending' => 'Pending orders',
                'completed' => 'Completed orders',
                'customers' => 'Customers',
                'products' => 'Active products',
            ] as $key => $label): ?>
                <div>
                    <dt><?= $label ?></dt>
                    <dd><?= number_format((int) $counts[$key]) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>

    <section class="dashboard-panel" aria-labelledby="recent-orders-title">
        <div class="dashboard-panel-heading">
            <h2 id="recent-orders-title">Recent orders</h2>
            <a href="/admin/orders">View all orders</a>
        </div>
        <?php if (!$recentOrders): ?>
            <p>No orders yet.</p>
        <?php else: ?>
            <div class="admin-activity">
                <table aria-labelledby="recent-orders-title">
                    <thead>
                        <tr>
                            <th scope="col">Order</th>
                            <th scope="col" class="admin-activity-amount">Total</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <th scope="row">
                                    <a href="/admin/orders/<?= (int) $order['id'] ?>"><?= View::escape($order['order_reference']) ?></a>
                                </th>
                                <td class="admin-activity-amount"><?= Money::cedis(
                                    Money::pesewas($order['total_amount']),
                                ) ?></td>
                                <td>
                                    <span class="admin-activity-status" data-status="<?= View::escape($order['status']) ?>">
                                        <?= View::escape(ucfirst(str_replace('_', ' ', $order['status']))) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="dashboard-panel" aria-labelledby="dashboard-sales-title">
        <div class="dashboard-panel-heading">
            <h2 id="dashboard-sales-title">Sales overview</h2>
            <a href="<?= View::escape(CatalogueUrl::listing('/admin/reports', ['from' => $from, 'to' => $to])) ?>">Open sales reports</a>
        </div>
        <?php
        $reportPath = '/admin';
        require __DIR__ . '/sales-summary.php';
        ?>
    </section>

    <nav aria-label="Inventory shortcuts">
        <a href="/admin/inventory?availability=discrepancy">View stock discrepancies</a>
    </nav>
</div>
