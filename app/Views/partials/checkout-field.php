<?php
/*
 * AI Contribution: 45%
 * Independent Contribution: 55%
 *
 * AI-assisted sections:
 * - AI assisted with 45% of the checkout field template, helping organize the
 *   markup structure, safe output escaping, and inline comments.
 *
 * My contribution:
 * - I built the remaining 55% of this page section by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display one checkout input with its value, required state, and validation error.
 use App\Core\View;
$fieldError = $errors[$field] ?? null;
?>
<div class="checkout-field">
    <label for="<?= $field ?>"><?= View::escape($label) ?><?= $required ? ' *' : ' (optional)' ?></label>
    <?php if ($field === 'instructions' || $field === 'address'): ?>
    <textarea id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $max ?>" rows="3"
    <?php else: ?>
    <input id="<?= $field ?>" name="<?= $field ?>" type="<?= $type ?? 'text' ?>" maxlength="<?= $max ?>"
    <?php endif; ?>
        <?= $required && empty($conditional) ? 'required' : '' ?>
        <?= !empty($autocomplete) ? 'autocomplete="' . View::escape($autocomplete) . '"' : '' ?>
        <?= $field === 'phone' ? 'inputmode="tel"' : '' ?>
        <?= $fieldError ? 'aria-invalid="true" aria-describedby="error-' . $field . '"' : '' ?>
        <?php if ($field === 'instructions' || $field === 'address'): ?>><?= View::escape($values[$field]) ?></textarea>
    <?php else: ?>value="<?= View::escape($values[$field]) ?>"><?php endif; ?>
    <?php if ($fieldError): ?>
        <p class="checkout-field-error" id="error-<?= $field ?>"><?= View::escape($fieldError) ?></p>
    <?php endif; ?>
</div>
