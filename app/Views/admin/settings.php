<?php
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI assisted with 50% of the settings view, helping structure the
 *   form inputs, accessibility attributes, and validation feedback.
 *
 * My contribution:
 * - I built the remaining 50% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display editable business settings and the draft and publication controls.

use App\Core\{Session, View};

$pickupMode = is_string($input['pickup_mode'] ?? null) ? $input['pickup_mode'] : '';
$pickupDetails = is_string($input['pickup_details'] ?? null) ? $input['pickup_details'] : '';
?>
<div class="business-settings">
    <header class="settings-heading">
        <h1>Business settings</h1>
        <p>Manage store pickup at checkout.</p>
    </header>

    <div class="settings-publication">
        <strong><?= $publishedAt ? 'Published' : 'Unpublished' ?></strong>
        <?php if ($publishedAt): ?>
            <p>Last published <?= View::escape($publishedAt) ?> UTC. Saving a draft keeps the current settings live.</p>
        <?php else: ?>
            <p>Publish to apply these settings to your storefront.</p>
        <?php endif; ?>
    </div>

    <?php if ($error): ?>
        <p class="form-error" role="alert"><?= View::escape($error) ?></p>
    <?php endif; ?>

    <form action="/actions/admin_settings_action.php" method="post">
        <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">

        <section class="settings-panel" aria-labelledby="pickup-settings-title">
            <h2 id="pickup-settings-title">Store pickup</h2>
            <p>Choose whether customers can collect their orders.</p>

            <label for="settings-pickup-mode">Pickup availability</label>
            <select id="settings-pickup-mode" name="pickup_mode">
                <option value="" <?= $pickupMode === '' ? 'selected' : '' ?>>Use store default</option>
                <option value="on" <?= $pickupMode === 'on' ? 'selected' : '' ?>>Enable pickup</option>
                <option value="off" <?= $pickupMode === 'off' ? 'selected' : '' ?>>Disable pickup</option>
            </select>

            <label for="settings-pickup-details">Pickup location and instructions</label>
            <textarea id="settings-pickup-details" name="pickup_details" rows="4" maxlength="2000" aria-describedby="settings-pickup-hint"><?= View::escape(
                $pickupDetails,
            ) ?></textarea>
            <p id="settings-pickup-hint" class="settings-hint">Include the address, collection hours and any instructions. Required when pickup is enabled.</p>
        </section>

        <div class="admin-button-group settings-actions">
            <button type="submit" name="action" value="publish">Publish settings</button>
            <button type="submit" name="action" value="draft" class="secondary">Save draft</button>
            <?php if ($publishedAt): ?>
                <button type="submit" name="action" value="unpublish" class="secondary">Unpublish</button>
            <?php endif; ?>
        </div>
    </form>
</div>
