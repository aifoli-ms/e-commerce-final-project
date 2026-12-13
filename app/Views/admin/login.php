<?php
/*
 * AI Contribution: 45%
 * Independent Contribution: 55%
 *
 * AI-assisted sections:
 * - AI assisted with 45% of the login view, helping structure the
 *   form inputs, accessibility attributes, and validation feedback.
 *
 * My contribution:
 * - I built the remaining 55% of this admin view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display the administrator sign-in form and any sign-in error.

use App\Core\{Session, View}; ?>
<section class="account-form auth-panel admin-login-panel" aria-labelledby="admin-login-title">
    <div class="auth-intro">
        <h1 id="admin-login-title">Admin sign in</h1>
        <p>Sign in to manage the Delish store.</p>
    </div>

    <?php if ($error): ?>
        <p class="form-error" role="alert"><?= View::escape($error) ?></p>
    <?php endif; ?>

    <form action="/actions/admin_login_action.php" method="post" class="stack-form auth-form">
        <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
        <div class="auth-field">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" autocomplete="username" maxlength="254" value="<?= View::escape(
                $email,
            ) ?>" required>
        </div>
        <div class="auth-field">
            <label for="password">Password</label>
            <div class="auth-password">
                <input type="password" id="password" name="password" autocomplete="current-password" maxlength="72" required>
            </div>
        </div>
        <button type="submit">Sign in</button>
    </form>
</section>
