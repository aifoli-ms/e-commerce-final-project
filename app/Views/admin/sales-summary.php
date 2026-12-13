<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the sales summary view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display date filters, sales totals, and the monthly sales comparison.
 use App\Core\{CatalogueUrl, Money, View};
$gross = (int) $report['totals']['gross'];
$refunded = (int) $report['totals']['refunded'];
$maximum = max([1, ...array_map('intval', array_column($report['months'], 'gross'))]);
?>
<form class="admin-filters" action="<?= \App\Core\View::escape(\App\Core\ActionUrl::path($reportPath)) ?>" method="get">
    <div>
        <label for="report-from">From</label>
        <input id="report-from" name="from" type="date" value="<?= View::escape($from) ?>" required>
    </div>
    <div>
        <label for="report-to">Through</label>
        <input id="report-to" name="to" type="date" value="<?= View::escape($to) ?>" required>
    </div>
    <button>Apply dates</button>
</form>
<dl class="admin-metrics">
    <div>
        <dt>Verified gross sales</dt>
        <dd><?= Money::cedis($gross) ?></dd>
    </div>
    <div>
        <dt>Net recorded sales</dt>
        <dd><?= Money::cedis($gross - $refunded) ?></dd>
    </div>
    <div>
        <dt>Paid orders in range</dt>
        <dd><?= (int) $report['totals']['paid_orders'] ?></dd>
    </div>
</dl>
<h2>Monthly sales</h2>
<?php if (!$report['months']): ?>
    <p>No verified sales in this range.</p>
<?php else: ?>
    <ul class="sales-bars" aria-label="Monthly gross sales">
        <?php foreach ($report['months'] as $month): ?>
            <li><span><?= View::escape($month['month']) ?></span>
    <meter min="0" max="<?= $maximum ?>" value="<?= (int) $month[
    'gross'
] ?>" aria-hidden="true"></meter><strong><?= Money::cedis((int) $month['gross']) ?></strong></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<h2 id="recent-transactions-title"><?= $report['transactionPage'] === null
    ? 'Recent verified transactions'
    : 'Verified transactions' ?></h2>
<?php if (!$report['recent']): ?>
    <p>No verified transactions in this range.</p>
<?php else: ?>
    <div class="admin-activity">
        <table aria-labelledby="recent-transactions-title">
            <thead>
                <tr>
                    <th scope="col">Order and payment reference</th>
                    <th scope="col" class="admin-activity-amount">Amount</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($report['recent'] as $transaction): ?>
                    <tr>
                        <th scope="row">
                            <a href="/admin/orders/<?= (int) $transaction['id'] ?>"><?= View::escape(
    $transaction['order_reference'],
) ?></a>
                            <span class="admin-activity-reference"><?= View::escape(
                                $transaction['transaction_reference'],
                            ) ?></span>
                        </th>
                        <td class="admin-activity-amount"><?= Money::cedis(
                            Money::pesewas($transaction['amount']),
                        ) ?></td>
                        <td>
                            <span class="admin-activity-status" data-status="<?= View::escape(
                                $transaction['status'],
                            ) ?>">
                                <?= View::escape(ucfirst($transaction['status'])) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($report['transactionPage'] !== null && $report['transactionLastPage'] > 1): ?>
        <?php
        $transactionPage = $report['transactionPage'];
        $dateFilter = ['from' => $from, 'to' => $to];
        ?>
        <nav class="admin-pagination" aria-label="Transaction pages">
            <?php if ($transactionPage > 1): ?>
                <a rel="prev" href="<?= View::escape(
                    CatalogueUrl::listing($reportPath, $dateFilter + ['page' => $transactionPage - 1]),
                ) ?>#recent-transactions-title">Previous</a>
            <?php endif; ?>
            <span>Page <?= $transactionPage ?> of <?= $report['transactionLastPage'] ?></span>
            <?php if ($transactionPage < $report['transactionLastPage']): ?>
                <a rel="next" href="<?= View::escape(
                    CatalogueUrl::listing($reportPath, $dateFilter + ['page' => $transactionPage + 1]),
                ) ?>#recent-transactions-title">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
