<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a minimal admin error section displaying an escaped message and back link.
 *
 * My contribution:
 * - I wrote this admin error view based on the semester lab
 *   template layout for Delish by Harness.
 */
// Display an admin error message inside the admin layout.
 use App\Core\View; ?>
<div class="admin-card">
<h1>Action unavailable</h1>
<p role="alert" class="form-error"><?= View::escape($message) ?></p>
<div class="admin-button-group">
    <a class="button secondary" href="/admin">Return to administration</a>
</div>
</div>
