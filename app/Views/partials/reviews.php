<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the reviews view, helping structure the
 *   display loops, status formatting, and safe output escaping.
 *
 * My contribution:
 * - I built the remaining 60% of this page section by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display review ratings, comments, and the purchase information allowed on the public page.
 use App\Core\{CatalogueUrl, View}; ?>
<section class="home-section" aria-labelledby="reviews-title">
    <h2 id="reviews-title" tabindex="-1">Customer reviews</h2>
    <?php if (!empty($reviewCount)): ?>
    <?php
    $summaryAverage = $average;
    $summaryCount = $reviewCount;
    $summaryLabel = !empty($fixtureReviews) ? 'approved' : 'verified';
    $summaryDistribution = $distribution;
    require __DIR__ . '/ratings-summary.php';
    ?>
    <?php endif; ?>
    <?php if (empty($reviews)): ?>
        <p>No approved reviews yet.</p>
    <?php else: ?>
        <div class="review-list">
            <?php foreach ($reviews as $review): ?>
                <article class="customer-review">
                    <h3><?= (int) $review['rating'] ?> out of 5</h3>
                    <?php if (!empty($review['title'])): ?>
                        <h4><?= View::escape($review['title']) ?></h4>
                    <?php endif; ?>
                    <p class="muted">
                        <?php if (!empty($review['reviewer'])): ?>
                            <strong><?= View::escape($review['reviewer']) ?></strong> ·
                        <?php endif; ?>
                        <?= !empty($review['fixture']) ? 'Approved review' : 'Verified purchase' ?> · <?= View::escape(
     $review['variant_size'],
 ) ?> ·
                <time datetime="<?= View::escape(substr($review['created_at'], 0, 10)) ?>"><?= View::escape(
    (new DateTimeImmutable($review['created_at'], new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Africa/Accra'))
        ->format('j M Y'),
) ?></time>
                    </p>
                    <?php if ($review['comment'] !== null): ?>
                        <p class="description"><?= View::escape($review['comment']) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (($reviewPageCount ?? 1) > 1): ?>
        <nav class="catalogue-pagination" aria-label="Review pages">
            <?php if ($reviewPage > 1): ?><a class="button secondary" rel="prev" href="<?= View::escape(
    CatalogueUrl::listing($productPath, $productQuery + ['review_page' => $reviewPage - 1]),
) ?>#reviews-title">Previous</a><?php endif; ?>
        <span>Page <?= $reviewPage ?> of <?= $reviewPageCount ?></span>
            <?php if ($reviewPage < $reviewPageCount): ?><a class="button secondary" rel="next" href="<?= View::escape(
    CatalogueUrl::listing($productPath, $productQuery + ['review_page' => $reviewPage + 1]),
) ?>#reviews-title">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
