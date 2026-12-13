'use strict';
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI assisted with 50% of this script, helping with DOM event listeners
 *   and progressive-enhancement checks.
 *
 * My contribution:
 * - I wrote the remaining 50%, connecting these client-side behaviours to
 *   the Delish by Harness page markup and form actions.
 */

// Add accessible show and hide controls to password fields.

// Create a separate toggle button for each password input.
for (const field of document.querySelectorAll('input[type="password"]')) {
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'secondary password-toggle';
    const label = field.labels?.[0]?.textContent.trim().toLowerCase() || 'password';
    toggle.setAttribute('aria-label', `Show ${label}`);
    toggle.textContent = 'Show password';
    toggle.setAttribute('aria-controls', field.id);
    // Change only the input visibility and update the button's accessible label.
    toggle.addEventListener('click', () => {
        const reveal = field.type === 'password';
        field.type = reveal ? 'text' : 'password';
        toggle.textContent = reveal ? 'Hide password' : 'Show password';
        toggle.setAttribute('aria-label', `${reveal ? 'Hide' : 'Show'} ${label}`);
    });
    field.after(toggle);
}
