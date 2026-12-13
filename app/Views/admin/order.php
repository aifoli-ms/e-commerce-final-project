<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the order view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display one order, its items and payments, and its allowed fulfilment actions.
 use App\Core\{Money,Session,View}; ?>
<div class="admin-page-heading">
    <h1><?= View::escape($order['order_reference']) ?></h1>
    <div class="admin-button-group">
        <a class="button secondary" href="/admin/orders">Back to orders</a>
    </div>
</div>
<p class="admin-review-meta">
    <span class="admin-activity-status" data-status="<?= View::escape($order['status']) ?>"><?= View::escape(ucfirst(str_replace('_', ' ', $order['status']))) ?></span>
    <?= View::escape(ucfirst($order['fulfilment_method'])) ?>
</p>
<div class="admin-detail-grid">
    <section class="admin-card">
        <h2>Customer and fulfilment</h2>
        <p><?= View::escape($order['customer_name']) ?><br><?= View::escape($order['customer_email']) ?><br><?= View::escape($order['customer_phone']) ?></p>
        <?php if ($order['delivery_location_name'] ?? null): ?>
            <p><?= View::escape($order['delivery_location_name']) ?></p>
        <?php endif; ?>
        <?php if ($order['fulfilment_estimate'] ?? null): ?>
            <p><?= View::escape($order['fulfilment_estimate']) ?>.</p>
        <?php endif; ?>
        <p class="description"><?= View::escape($order['fulfilment_method']==='pickup'?($order['pickup_details'] ?? ''):($order['delivery_zone_name'] ?? '')."\n".$order['delivery_address']) ?></p>
        <h2>Order items</h2>
        <ul class="admin-line-items">
            <?php foreach ($items as $item): ?>
                <li>
                    <div>
                        <strong><?= View::escape($item['product_name']) ?></strong>
                        <span class="admin-activity-reference"><?= View::escape($item['variant_size']) ?> · <?= (int) $item['quantity'] ?> × <?= Money::format($item['unit_price']) ?></span>
                        <?php if ($item['sku_snapshot']): ?>
                            <span class="admin-activity-reference">SKU <?= View::escape($item['sku_snapshot']) ?></span>
                        <?php endif; ?>
                    </div>
                    <strong class="admin-activity-amount"><?= Money::format($item['line_subtotal']) ?></strong>
                </li>
            <?php endforeach; ?>
        </ul>
        <dl class="admin-key-values admin-order-totals">
            <div><dt>Subtotal</dt><dd><?= Money::format($order['subtotal']) ?></dd></div>
            <div><dt>Delivery</dt><dd><?= Money::format($order['delivery_fee']) ?></dd></div>
            <div><dt>Total</dt><dd><?= Money::format($order['total_amount']) ?></dd></div>
        </dl>
    </section>
    <aside class="admin-card">
        <h2>Next action</h2>
        <?php if ($transitions): ?>
            <form method="post" action="/actions/admin_transition_action.php" class="stack-form">
                <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
                <input type="hidden" name="expected" value="<?= View::escape($order['status']) ?>">
                <label for="next-status">Permitted status</label>
                <select id="next-status" name="status">
                    <?php foreach ($transitions as $next): ?>
                        <option value="<?= $next ?>"><?= View::escape(str_replace('_',' ',$next)) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (in_array('cancelled',$transitions,true)): ?>
                    <label for="cancellation-reason">Cancellation reason</label>
                    <input id="cancellation-reason" name="reason" maxlength="300" required>
                <?php endif; ?>
                <?php if (in_array('collected',$transitions,true)): ?>
                    <label for="collection-reference">Order reference presented at pickup</label>
                    <input id="collection-reference" name="collection_reference" maxlength="27" required>
                <?php endif; ?>
                <button type="submit">Update order status</button>
            </form>
        <?php else: ?>
            <p>No status changes are available.</p>
        <?php endif; ?>
    </aside>
</div>
<section class="admin-section">
    <h2>Payment records</h2>
    <?php if (!$payments): ?>
        <p>No payment attempts recorded. Paystack is available when configured.</p>
    <?php else: ?>
        <div class="table-scroll" role="region" tabindex="0" aria-label="Payment records">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col">Acceptance / verification</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><?= View::escape($payment['transaction_reference']) ?></td>
                            <td><?= Money::format($payment['amount']) ?> <?= View::escape($payment['currency']) ?></td>
                            <td><?= View::escape($payment['status']) ?><br>Checkout: <?= View::escape($payment['initialization_state']) ?></td>
                            <td><?= $payment['accepted_for_order']?'Accepted for order':'Not accepted' ?> · <?= $payment['verified_at']===null?'Unverified':View::escape($payment['verified_at']).' UTC' ?><?php if ($payment['reconciliation_reason']!==null): ?>
                                    <p class="form-error">Review: <?= View::escape($payment['reconciliation_reason']) ?>. Provider amount: <?= $payment['provider_amount']===null?'unknown':(int)$payment['provider_amount'].' subunits' ?> <?= View::escape($payment['provider_currency'] ?? '') ?></p>
                                <?php endif; ?>
                                <?php if ($payment['status']==='success' && !$payment['accepted_for_order']): ?>
                                    <p class="form-error">Successful charge not accepted for fulfilment. This payment needs manual reconciliation.</p>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<section class="admin-section">
    <h2>Status history</h2>
    <?php if (!$history): ?>
        <p>No administrator status changes recorded.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($history as $entry): $details=json_decode($entry['details'],true); ?>
                <li><?= View::escape($entry['created_at']) ?> UTC · <?= View::escape($details['from'] ?? '') ?> → <?= View::escape($details['to'] ?? '') ?><?php if (!empty($details['reason'])): ?> · <?= View::escape($details['reason']) ?><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
