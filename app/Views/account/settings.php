<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the settings view, helping structure the
 *   rendering loops, form fields, and safe HTML escaping.
 *
 * My contribution:
 * - I built the remaining 65% of this account view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show the forms for updating the customer profile and password.
 use App\Core\{Session, View}; ?>
<div class="account-settings">
    <header class="account-overview account-settings-heading">
        <h1>Account settings</h1>
        <a href="/account">Back to your account</a>
    </header>

    <?php if ($error): ?>
        <p class="form-error" role="alert"><?= View::escape($error) ?></p>
    <?php endif; ?>

    <div class="account-settings-grid">
        <section class="account-panel account-settings-panel" aria-labelledby="profile-title">
            <h2 id="profile-title">Profile details</h2>
            <dl class="account-settings-email">
                <dt>Sign-in email</dt>
                <dd><?= View::escape($user['email']) ?></dd>
            </dl>
            <form class="account-settings-form" method="post" action="/actions/account_settings_action.php">
                <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                <input type="hidden" name="action" value="profile">
                <?php foreach ([
                    'first_name' => ['First name', 'text', 'given-name', 100],
                    'last_name' => ['Last name', 'text', 'family-name', 100],
                    'phone' => ['Phone number (optional)', 'tel', 'tel', 32],
                ] as $field => [$label, $type, $autocomplete, $max]): ?>
                    <div class="account-settings-field">
                        <label for="<?= $field ?>"><?= $label ?></label>
                        <input id="<?= $field ?>" name="<?= $field ?>" type="<?= $type ?>"
                            autocomplete="<?= $autocomplete ?>" maxlength="<?= $max ?>"
                            value="<?= View::escape($user[$field] ?? '') ?>" <?= $field !== 'phone' ? 'required' : '' ?>>
                    </div>
                <?php endforeach; ?>
                <button type="submit">Save profile</button>
            </form>
        </section>

        <section class="account-panel account-settings-panel" aria-labelledby="password-title">
            <h2 id="password-title">Change password</h2>
            <form class="account-settings-form" method="post" action="/actions/account_settings_action.php">
                <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
                <input type="hidden" name="action" value="password">
                <?php foreach ([
                    'current_password' => ['Current password', 'current-password'],
                    'password' => ['New password', 'new-password'],
                    'confirm_password' => ['Confirm new password', 'new-password'],
                ] as $field => [$label, $autocomplete]): ?>
                    <div class="account-settings-field">
                        <label for="<?= $field ?>"><?= $label ?></label>
                        <div class="account-settings-password">
                            <input id="<?= $field ?>" name="<?= $field ?>" type="password"
                                autocomplete="<?= $autocomplete ?>" maxlength="72" required>
                        </div>
                    </div>
                <?php endforeach; ?>
                <button type="submit">Change password</button>
            </form>
        </section>
    </div>
</div>
<script src="/assets/js/account.js" defer></script>
