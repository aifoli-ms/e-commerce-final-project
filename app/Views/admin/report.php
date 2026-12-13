<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the report view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display the selected sales report, including category sales and transactions.
 use App\Core\{Money, View}; ?>
<h1>Sales reports</h1>
<?php
$reportPath = '/admin/reports';
require __DIR__ . '/sales-summary.php';
?>
<?php
$categorySales = $report['category'];
$categoryTotal = array_sum(array_map(static fn(array $row): int => (int) $row['amount'], $categorySales));
?>
<section class="admin-section category-sales" aria-labelledby="category-sales-title">
    <div class="category-sales-heading">
        <h2 id="category-sales-title">Product sales by category</h2>
        <p class="category-sales-total">
            <span>Total product sales</span>
            <strong><?= Money::cedis($categoryTotal) ?></strong>
        </p>
    </div>
    <?php if ($categorySales && $categoryTotal > 0): ?>
        <ul class="category-sales-list" role="list">
            <?php foreach ($categorySales as $category): ?>
                <?php
                $amount = (int) $category['amount'];
                $share = number_format($amount / $categoryTotal * 100, 1, '.', '');
                ?>
                <li class="category-sales-row">
                    <div class="category-sales-values">
                        <strong><?= View::escape($category['name']) ?></strong>
                        <strong><?= Money::cedis($amount) ?></strong>
                    </div>
                    <div class="category-sales-share">
                        <meter min="0" max="<?= $categoryTotal ?>" value="<?= $amount ?>" aria-hidden="true"></meter>
                        <span><?= $share ?>% of sales</span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="category-sales-empty">No product sales recorded for this period.</p>
    <?php endif; ?>
</section>
