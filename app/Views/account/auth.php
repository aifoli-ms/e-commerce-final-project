<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of the auth view, helping structure the
 *   form inputs, accessibility attributes, and validation feedback.
 *
 * My contribution:
 * - I built the remaining 70% of this account view by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Show either the sign-in or registration form and any submitted values or errors.

use App\Core\{Session, View};

$value = static fn(string $key): string => View::escape(is_string($input[$key] ?? null) ? $input[$key] : '');
$isLogin = $mode === 'login';
?>
<section class="account-form auth-panel">
    <div class="auth-intro">
        <p class="eyebrow">Your Delish account</p>
        <h1><?= $isLogin ? 'Welcome back.' : 'Create an account' ?></h1>
        <p><?= $isLogin ? 'Sign in to view your orders.' : 'Create an account to keep track of your orders.' ?></p>
    </div>
    <?php if ($error): ?>
        <div class="form-error" role="alert">
            <h2>Please check your details</h2>
            <p><?= View::escape($error) ?></p>
        </div>
    <?php endif; ?>

    <form method="post" action="/actions/<?= $mode ?>_action.php" class="stack-form auth-form">
        <input type="hidden" name="next" value="<?= View::escape($next) ?>">
        <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
        <?php if (!$isLogin): ?>
            <div class="auth-field">
                <label for="first_name">First name</label>
                <input id="first_name" name="first_name" value="<?= $value(
                    'first_name',
                ) ?>" autocomplete="given-name" maxlength="100" required>
            </div>
            <div class="auth-field">
                <label for="last_name">Last name</label>
                <input id="last_name" name="last_name" value="<?= $value(
                    'last_name',
                ) ?>" autocomplete="family-name" maxlength="100" required>
            </div>
            <div class="auth-field">
                <label for="phone">Phone number (optional)</label>
                <input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="32" value="<?= $value(
                    'phone',
                ) ?>">
            </div>
        <?php endif; ?>
        <div class="auth-field">
            <label for="email">Email address</label>
            <input id="email" type="email" name="email" value="<?= $value(
                'email',
            ) ?>" autocomplete="email" maxlength="254" required>
        </div>
        <div class="auth-field">
            <label for="password">Password</label>
            <div class="auth-password">
                <input id="password" type="password" name="password" autocomplete="<?= $isLogin
                    ? 'current-password'
                    : 'new-password' ?>" <?= $isLogin ? '' : 'minlength="12"' ?> maxlength="72" required>
            </div>
        </div>
        <?php if (!$isLogin): ?>
            <div class="auth-field">
                <label for="confirm_password">Confirm password</label>
                <div class="auth-password">
                    <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required maxlength="72">
                </div>
            </div>
        <?php endif; ?>
        <button type="submit"><?= $isLogin ? 'Sign in' : 'Create account' ?></button>
    </form>

    <div class="auth-links">
        <p><?php if ($isLogin): ?>New to Delish? <a href="/register?next=<?= rawurlencode(
    $next,
) ?>">Create an account</a><?php else: ?>Already registered? <a href="/login?next=<?= rawurlencode(
    $next,
) ?>">Sign in</a><?php endif; ?>
        </p>
        <a href="/shop">Continue browsing</a>
    </div>
</section>

<script src="/assets/js/account.js" defer></script>
