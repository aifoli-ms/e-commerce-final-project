'use strict';
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this script, helping with DOM event handling
 *   in updateQuantity() and updatePack() and browser edge cases.
 *
 * My contribution:
 * - I wrote the remaining 70%, connecting these client-side behaviours to
 *   the Delish by Harness page markup and form actions.
 */

// Update product pack selection, quantities, totals, and image previews in the browser.

const product = document.querySelector('[data-product-detail]');
const previewLink = product?.querySelector('[data-image-preview]');
const photoDialog = product?.querySelector('.product-photo-dialog');
// Open the larger product image in a dialog while preserving modified-click behaviour.
if (previewLink && typeof photoDialog?.showModal === 'function') {
    photoDialog.addEventListener('close', () => previewLink.focus({ preventScroll: true }));
    previewLink.addEventListener('click', (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        photoDialog.querySelector('img').src = previewLink.href;
        photoDialog.showModal();
    });
}

const selection = product?.querySelector('#pack-options');
const purchase = product?.querySelector('#product-add');
if (selection && purchase) {
    const quantity = purchase.elements.quantity;
    const button = purchase.querySelector('.product-add-button');
    const progress = purchase.querySelector('[data-cart-progress]');
    const stock = product.querySelector('#pack-stock');
    const steps = [...purchase.querySelectorAll('[data-quantity-step]')];
    const unit = product.querySelector('#unit-price');
    const subtotal = product.querySelector('#product-subtotal');
    const sku = product.querySelector('#pack-sku');
    const size = product.querySelector('#pack-size');
    const moneyFormat = new Intl.NumberFormat('en-GH');
    // Format the selected price using whole pesewas.
    const cedis = (pesewas) => {
        const fraction = pesewas % 100;
        const whole = (pesewas - fraction) / 100;
        return 'GH₵' + moneyFormat.format(whole) + '.' + String(fraction).padStart(2, '0');
    };
    let submitting = false;

    // Update the subtotal and keep quantity buttons within the pack's limits.
    function updateQuantity() {
        const count = quantity.valueAsNumber;
        const valid = !quantity.disabled && quantity.validity.valid;
        const pack = selection.querySelector('[aria-current="true"]');
        subtotal.value = valid && pack ? cedis(Number(pack.dataset.pesewas) * count) : '—';
        for (const step of steps) {
            step.disabled =
                quantity.disabled ||
                (Number.isFinite(count) &&
                    (step.dataset.quantityStep === '1' ? count >= Number(quantity.max) : count <= 1));
        }
    }

    // Update the submitted variant, price, stock message, and quantity limit for the selected pack.
    function updatePack() {
        const pack = selection.querySelector('[aria-current="true"]');
        if (!pack) return;
        const available = Number(pack.dataset.stock);
        const max = Math.max(1, Math.min(99, available));
        purchase.elements.variant_id.value = pack.dataset.variant;
        quantity.max = String(max);
        quantity.disabled = available === 0;
        quantity.value = String(Math.min(max, Math.max(1, Math.floor(quantity.valueAsNumber || 1))));
        button.disabled = available === 0 || submitting;
        size.textContent = pack.dataset.size;
        if (sku) sku.textContent = pack.dataset.sku;
        unit.textContent = cedis(Number(pack.dataset.pesewas));
        stock.textContent = available > 0 ? available + ' in stock' : 'Out of stock';
        stock.classList.toggle('product-availability', available > 0);
        stock.classList.toggle('muted', available === 0);

        const back = purchase.elements.back;
        if (back) {
            const target = new URL(back.value, location.origin);
            target.searchParams.set('variant', pack.dataset.variant);
            back.value = target.pathname + target.search;
        }
        updateQuantity();
    }

    // Switch pack options without reloading and keep the current option in the page address.
    selection.addEventListener('click', (event) => {
        const pack = event.target.closest('a[data-variant]');
        if (!pack || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        selection.querySelector('[aria-current="true"]')?.removeAttribute('aria-current');
        pack.setAttribute('aria-current', 'true');
        updatePack();
        history.replaceState(null, '', pack.href);
        for (const link of document.querySelectorAll('.review-list ~ .catalogue-pagination a')) {
            const reviewPage = new URL(link.href);
            reviewPage.searchParams.set('variant', pack.dataset.variant);
            link.href = reviewPage.href;
        }
    });
    quantity.addEventListener('input', updateQuantity);
    for (const step of steps) {
        step.hidden = false;
        step.addEventListener('click', () => {
            const count = Math.floor(quantity.valueAsNumber || 1);
            quantity.value = String(
                Math.min(Number(quantity.max), Math.max(1, count + Number(step.dataset.quantityStep))),
            );
            updateQuantity();
        });
    }
    // Show progress and prevent another add-to-cart submission while this one is pending.
    purchase.addEventListener('submit', (event) => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        submitting = true;
        button.disabled = true;
        button.textContent = 'Adding…';
        progress.textContent = 'Adding to your cart.';
    });
    // Restore purchase controls after returning through browser navigation.
    window.addEventListener('pageshow', () => {
        submitting = false;
        button.textContent = 'Add to cart';
        progress.textContent = '';
        updatePack();
    });
    updatePack();
}
