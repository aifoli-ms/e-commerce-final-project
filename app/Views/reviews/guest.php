<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short HTML section displaying the guest review verification form.
 *
 * My contribution:
 * - I wrote this guest review verification form for
 *   Delish by Harness.
 */
// Show the form used to verify a guest purchase before reviewing it.
 use App\Core\Session; ?>
<section class="account-form">
    <p class="eyebrow">Guest purchase</p>
    <h1>Verify your purchase</h1>
    <p id="proof-help">If you already have a guest review verification code, enter it below. Codes expire after seven days.</p>
    <form action="/actions/review_proof_action.php" method="post" class="stack-form" id="review-proof-form">
        <input type="hidden" name="csrf" value="<?= Session::csrf() ?>">
        <label for="proof">Verification code</label><textarea id="proof" name="proof" maxlength="256" required autocomplete="off" spellcheck="false" aria-describedby="proof-help"></textarea>
        <button type="submit">Continue to your review</button>
    </form>
    <p><a href="/login">Sign in to review an account purchase</a></p>
    <noscript><p>Paste your existing verification code above to continue.</p>
    </noscript>
</section>
<script src="/assets/js/review-proof.js" defer></script>
