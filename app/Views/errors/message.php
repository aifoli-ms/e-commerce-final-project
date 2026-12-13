<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a minimal HTML section rendering an escaped error title, message, and optional link.
 *
 * My contribution:
 * - I wrote this error view following the semester lab template
 *   style for Delish by Harness.
 */
// Display a safe error message and an optional link for returning or retrying.
 use App\Core\View; ?>
<h1><?= View::escape($title) ?></h1>
<p><?= View::escape($message) ?></p>
<?php if (!empty($retryPath)): ?>
    <p><a class="button" href="<?= View::escape($retryPath) ?>"><?= View::escape($retryLabel) ?></a></p>
<?php endif; ?>
<p><a href="/">Return home</a></p>
