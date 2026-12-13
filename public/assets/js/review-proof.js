'use strict';
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short 13-line script reading a URL-fragment proof token and submitting the form.
 *
 * My contribution:
 * - I wrote this helper to pass guest review tokens from the
 *   URL fragment into the Delish by Harness verification form.
 */

// Read a guest purchase code from the URL fragment and submit it through the verification form.
// Remove the private code from the address bar and browser history before submitting it.
(() => {
    const proof = new URLSearchParams(window.location.hash.slice(1)).get('proof');
    if (window.location.hash) {
        window.history.replaceState(null, '', window.location.pathname);
    }
    // Ignore missing or oversized codes before touching the verification form.
    if (!proof || proof.length > 256) return;
    const form = document.getElementById('review-proof-form');
    const input = document.getElementById('proof');
    if (!form || !input) return;
    input.value = proof;
    form.requestSubmit();
})();
