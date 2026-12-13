'use strict';
/*
 * AI Contribution: 45%
 * Independent Contribution: 55%
 *
 * AI-assisted sections:
 * - AI assisted with 45% of this script, helping with DOM event handling
 *   in refreshSteps() and browser edge cases.
 *
 * My contribution:
 * - I wrote the remaining 55%, connecting these client-side behaviours to
 *   the Delish by Harness page markup and form actions.
 */

// Improve cart quantity controls, submission feedback, and the added-to-cart dialog.

for (const form of document.querySelectorAll('form[action$="/cart"]:not(#product-add), form[action$="/actions/cart_action.php"]:not(#product-add)')) {
    const buttons = [...form.querySelectorAll('button')];
    const stepButtons = buttons.filter((button) => button.hasAttribute('data-cart-step'));
    const quantity = form.querySelector('input[name="quantity"]:not([type="hidden"])');
    const update = form.querySelector('button[type="submit"]');
    let submitting = false;
    let submitter = null;
    let originalText = '';

    // Keep the increase and decrease buttons within the allowed quantity limits.
    function refreshSteps() {
        if (!quantity) return;
        const count = quantity.valueAsNumber;
        const max = Number(quantity.max);
        for (const step of stepButtons) {
            step.disabled = submitting || (step.dataset.cartStep === '1' ? count >= max : count <= 1);
        }
    }

    // Enable quantity step buttons when the browser supports normal form submission.
    if (quantity && typeof form.requestSubmit === 'function') {
        for (const step of stepButtons) {
            step.hidden = false;
            step.addEventListener('click', () => {
                const count = Math.trunc(quantity.valueAsNumber || 1);
                const next = Math.min(Number(quantity.max), Math.max(1, count + Number(step.dataset.cartStep)));
                quantity.value = String(next);
                form.requestSubmit(update);
            });
        }
        quantity.addEventListener('input', refreshSteps);
        refreshSteps();
    }

    // Prevent repeated submissions while the current cart change is being sent.
    form.addEventListener('submit', (event) => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        submitting = true;
        submitter = event.submitter;
        form.setAttribute('aria-busy', 'true');
        if (submitter) {
            originalText = submitter.textContent;
            const action =
                submitter.name === 'action' ? submitter.value : form.querySelector('input[name="action"]')?.value;
            submitter.textContent =
                action === 'add' ? 'Adding…' : action === 'clear' || action === 'remove' ? 'Removing…' : 'Updating…';
            submitter.setAttribute('aria-disabled', 'true');
        }
        refreshSteps();
    });

    // Restore the form controls when the browser returns to this page.
    window.addEventListener('pageshow', () => {
        submitting = false;
        form.removeAttribute('aria-busy');
        if (submitter) {
            submitter.textContent = originalText;
            submitter.removeAttribute('aria-disabled');
        }
        refreshSteps();
    });
}

// Show the added-to-cart confirmation as a dialog when the browser supports it.
const addedDialog = document.getElementById('cart-added-dialog');
if (typeof addedDialog?.showModal === 'function') {
    const returnFocus =
        document.querySelector('#product-add button[type="submit"]:enabled') ??
        document.querySelector('.header-actions a[href$="/cart"]');
    document.getElementById('cart-added-fallback').hidden = true;
    addedDialog.addEventListener('close', () => returnFocus?.focus());
    addedDialog.showModal();
}
