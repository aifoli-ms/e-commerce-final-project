<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the index view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this account view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show the signed-in customer's details and their filtered order history.

use App\Core\{Money, Session, View};
use App\Models\OrderRepository;

$hasOrders = $history['total'] > 0;
$isAdmin = $user['role'] === 'admin';
?>
<div class="account-dashboard">
    <header class="account-overview">
        <div>
            <h1>Your account</h1>
            <p class="account-name"><?= View::escape($user['first_name'] . ' ' . $user['last_name']) ?></p>
            <p><?= View::escape($user['email']) ?></p>
            <?php if ($user['phone']): ?>
                <p><?= View::escape($user['phone']) ?></p>
            <?php endif; ?>
        </div>
        <form method="post" action="/actions/logout_action.php">
            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
            <button type="submit" class="secondary">Sign out</button>
        </form>
    </header>

    <div class="account-dashboard-grid">
        <nav class="account-panel account-shortcuts" aria-label="Account links">
            <a href="/account/settings">Account settings</a>
            <?php if ($isAdmin): ?>
                <a href="/admin">Open administration</a>
            <?php endif; ?>
        </nav>

        <section class="account-panel account-history" id="order-history" aria-labelledby="order-history-title">
            <div class="account-history-heading">
                <div>
                    <h2 id="order-history-title">Order history</h2>
                    <?php if ($hasOrders): ?>
                        <p><?= $history['total'] ?> <?= $history['total'] === 1 ? 'order' : 'orders' ?> placed</p>
                    <?php endif; ?>
                </div>
                <?php if ($hasOrders): ?>
                    <a class="button secondary" href="/shop">Continue shopping</a>
                <?php endif; ?>
            </div>

            <?php if ($hasOrders): ?>
                <form method="get" action="/actions/account_action.php#order-history" class="account-order-filter">
                    <div>
                        <label for="order-status">Order status</label>
                        <select id="order-status" name="status">
                            <?php foreach (OrderRepository::CUSTOMER_FILTERS as $filter): ?>
                                <?php if ($filter === 'refunded' && $status !== $filter): ?>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <option value="<?= $filter ?>" <?= $status === $filter
    ? 'selected'
    : '' ?>><?= $filter === '' ? 'All statuses' : View::escape(ucfirst(str_replace('_', ' ', $filter))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit">Apply filter</button>
                </form>
            <?php endif; ?>

            <?php if (!$history['orders']): ?>
                <div class="account-history-empty">
                    <?php if ($hasOrders): ?>
                        <h3>No orders match this status</h3>
                        <a class="button secondary" href="/account#order-history">View all orders</a>
                    <?php else: ?>
                        <h3>No orders yet</h3>
                        <p>Your orders will appear here once you check out.</p>
                        <a class="button" href="/shop">Shop products</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <ul class="account-order-list">
                    <?php foreach ($history['orders'] as $order): ?>
                        <?php
                        $date = (new DateTimeImmutable($order['created_at'], new DateTimeZone('UTC')))->setTimezone(
                            new DateTimeZone('Africa/Accra'),
                        );
                        $payment = $order['payment_status'] ?? 'unpaid';
                        ?>
                        <li class="account-order">
                            <div class="account-order-heading">
                                <div>
                                    <a href="/order?reference=<?= rawurlencode(
                                        $order['order_reference'],
                                    ) ?>"><?= View::escape($order['order_reference']) ?></a>
                                    <time datetime="<?= $date->format('Y-m-d') ?>"><?= $date->format('j M Y') ?></time>
                                </div>
                                <span class="account-order-status" data-status="<?= View::escape(
                                    $order['status'],
                                ) ?>"><?= View::escape(ucfirst(str_replace('_', ' ', $order['status']))) ?></span>
                            </div>
                            <dl class="account-order-details">
                                <div><dt>Total</dt><dd><?= Money::cedis(
                                    Money::pesewas($order['total_amount']),
                                ) ?></dd></div>
                                <div><dt>Fulfilment</dt><dd><?= View::escape(
                                    ucfirst($order['fulfilment_method']),
                                ) ?></dd></div>
                                <div><dt>Payment</dt><dd><?= View::escape(
                                    $payment === 'success' ? 'Successful' : ucfirst($payment),
                                ) ?></dd></div>
                            </dl>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($history['last'] > 1): ?>
                <nav class="account-actions" aria-label="Order pages">
                    <?php if ($history['page'] > 1): ?>
                        <a href="/account?status=<?= rawurlencode($status) ?>&amp;page=<?= $history['page'] -
    1 ?>#order-history">Previous</a>
                    <?php endif; ?>
                    <span>Page <?= $history['page'] ?> of <?= $history['last'] ?></span>
                    <?php if ($history['page'] < $history['last']): ?>
                        <a href="/account?status=<?= rawurlencode($status) ?>&amp;page=<?= $history['page'] +
    1 ?>#order-history">Next</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </div>
</div>
