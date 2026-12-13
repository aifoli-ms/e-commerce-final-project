<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of the password view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 60% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display the administrator password-change form and any validation error.

use App\Core\{Session, View};

$fields = [
    'current_password' => 'Current password',
    'password' => 'New password',
    'confirm_password' => 'Confirm new password',
];
?>
<h1>Change password</h1>

<div class="admin-password-layout">
    <section class="admin-card" aria-labelledby="admin-password-form-title">
        <h2 id="admin-password-form-title">Administrator password</h2>
        <?php if ($error): ?>
            <p class="form-error" role="alert"><?= View::escape($error) ?></p>
        <?php endif; ?>

        <form class="stack-form auth-form" action="/actions/admin_password_action.php" method="post">
            <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
            <?php foreach ($fields as $field => $label): ?>
                <div class="auth-field">
                    <label for="<?= $field ?>"><?= View::escape($label) ?></label>
                    <div class="auth-password">
                        <input id="<?= $field ?>" name="<?= $field ?>" type="password"
                            autocomplete="<?= $field === 'current_password' ? 'current-password' : 'new-password' ?>"
                            maxlength="72"<?= $field === 'password'
                                ? ' aria-describedby="admin-password-hint"'
                                : '' ?> required>
                    </div>
                    <?php if ($field === 'password'): ?>
                        <p id="admin-password-hint" class="muted">Use 12–72 bytes. Some characters use more than one byte.</p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <div class="admin-button-group admin-password-actions">
                <button type="submit">Change password</button>
            </div>
        </form>
    </section>

    <aside class="admin-card admin-password-session" aria-labelledby="admin-password-session-title">
        <h2 id="admin-password-session-title">Other sessions</h2>
        <p>Changing your password signs out your other sessions. You’ll stay signed in here.</p>
    </aside>
</div>
