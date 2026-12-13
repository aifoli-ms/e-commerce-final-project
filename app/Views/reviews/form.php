<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the form view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 70% of this reviews view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show a purchase review form or the status of the review already submitted.
 use App\Core\{Session, View}; ?>
<section class="account-form">
    <p class="eyebrow">Verified purchase</p>
    <h1>Review your purchase</h1>
    <h2><?= View::escape($item['product_name']) ?></h2>
    <p><?= View::escape($item['variant_size']) ?></p>
    <?php if ($error): ?>
        <div class="form-error" role="alert">
            <p><?= View::escape($error) ?></p>
        </div>
    <?php endif; ?>
    <?php if ($existing): ?>
        <p class="status-notice">A review has already been submitted for this purchased item. Status: <?= View::escape(
            $existing['status'],
        ) ?>.</p>
    <?php else: ?>
        <p>Your review will be checked before it appears publicly. Please avoid including personal contact details.</p>
        <form action="/actions/review_action.php" method="post" class="stack-form">
            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
            <input type="hidden" name="item" value="<?= (int) $item['id'] ?>">
            <label for="review-rating">Rating</label>
            <select id="review-rating" name="rating" required>
                <option value="">Choose a rating</option>
                <?php foreach ([1, 2, 3, 4, 5] as $rating): ?>
                    <option value="<?= $rating ?>" <?= ($input['rating'] ?? '') === (string) $rating
    ? 'selected'
    : '' ?>><?= $rating ?> out of 5</option>
                <?php endforeach; ?>
            </select>
            <label for="review-comment">Your review (optional)</label><textarea id="review-comment" name="comment" maxlength="2000" aria-describedby="comment-help"><?= View::escape(
                $input['comment'] ?? '',
            ) ?></textarea><p id="comment-help">Up to 2,000 characters.</p>
            <button type="submit">Submit for moderation</button>
        </form>
    <?php endif; ?>
    <p><a href="/product?id=<?= (int) $item['product_id'] ?>">View product</a></p>
</section>
