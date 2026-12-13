<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the reviews view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display purchase reviews with controls for changing their moderation status.
 use App\Core\{Session, View}; ?>
<h1>Review moderation</h1>
<p>Only reviews from eligible verified purchases can be approved.</p>
<nav class="filters" aria-label="Review filters">
    <?php foreach (
        ['pending', 'approved', 'rejected']
        as $filter
    ): ?><a href="/admin/reviews?status=<?= $filter ?>" <?= $status === $filter
    ? 'aria-current="page"'
    : '' ?>><?= ucfirst($filter) ?></a><?php endforeach; ?>
</nav>
<?php if (!$listing['rows']): ?>
    <p class="empty-state">No <?= View::escape($status) ?> reviews.</p>
<?php else: ?>
    <div class="admin-review-list">
    <?php foreach ($listing['rows'] as $review): ?>
    <article class="admin-card">
        <h2><?= View::escape($review['product_name']) ?></h2>
        <p class="admin-review-meta">
            <strong><?= (int) $review['rating'] ?> out of 5</strong>
            <span class="admin-activity-status" data-status="<?= View::escape($review['status']) ?>"><?= View::escape(
    ucfirst($review['status']),
) ?></span>
            <a href="/admin/orders?q=<?= rawurlencode($review['order_reference']) ?>"><?= View::escape(
    $review['order_reference'],
) ?></a>
        </p>
        <?php if (!empty($review['comment'])): ?>
            <p class="description"><?= View::escape($review['comment']) ?></p>
        <?php endif; ?>
        <form method="post" action="/actions/admin_moderate_action.php" class="admin-filters">
            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
            <input type="hidden" name="id" value="<?= (int) $review['id'] ?>">
            <input type="hidden" name="expected" value="<?= View::escape($review['status']) ?>">
            <div>
                <label for="moderate-<?= (int) $review['id'] ?>">Moderation status</label>
                <select id="moderate-<?= (int) $review['id'] ?>" name="status">
                    <?php foreach (['pending', 'approved', 'rejected'] as $option): ?>
                        <option value="<?= $option ?>" <?= $review['status'] === $option
    ? 'selected'
    : '' ?>><?= ucfirst($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Save moderation</button>
        </form>
    </article>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($page > 1 || $listing['count'] > 50): ?>
    <nav aria-label="Review pages" class="admin-pagination">
        <?php if ($page > 1): ?><a href="/admin/reviews?status=<?= $status ?>&amp;page=<?= $page -
    1 ?>">Previous</a><?php endif; ?>
        <span>Page <?= $page ?></span>
        <?php if ($page * 50 < $listing['count']): ?><a href="/admin/reviews?status=<?= $status ?>&amp;page=<?= $page +
    1 ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
