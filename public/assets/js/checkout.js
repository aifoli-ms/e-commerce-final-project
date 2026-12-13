'use strict';
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this script, helping with DOM event handling
 *   in updateLocations() and updateFulfilment() and browser edge cases.
 *
 * My contribution:
 * - I wrote the remaining 70%, connecting these client-side behaviours to
 *   the Delish by Harness page markup and form actions.
 */

// Update delivery choices and displayed totals while keeping server validation authoritative.

const form = document.querySelector('.checkout-form');
if (form) {
    const method = form.elements.method;
    const zone = form.elements.zone;
    const location = form.elements.location;
    // Keep the original location groups so the list can change with the selected zone.
    const groups = new Map(
        Array.from(location?.querySelectorAll('optgroup[data-zone]') || [], (group) => [group.dataset.zone, group]),
    );
    const destination = location || zone;

    // Only offer locations in the selected delivery zone and keep a previous valid choice.
    function updateLocations() {
        if (!location) return;
        const previous = location.value;
        const placeholder = location.options[0];
        placeholder.textContent = zone.value ? 'Choose a city or town' : 'Choose a delivery zone first';
        const group = groups.get(zone.value);
        location.replaceChildren(placeholder, ...(group ? [group] : []));
        location.value = Array.from(location.options).some((option) => option.value === previous) ? previous : '';
        location.disabled = !group;
    }
    const delivery = form.querySelector('#delivery-fields');
    const pickup = form.querySelector('#pickup-information');
    const fee = document.querySelector('#checkout-fee');
    const total = document.querySelector('#checkout-total');
    const totalLabel = document.querySelector('.checkout-grand-total dt');
    const note = document.querySelector('#checkout-total-note');
    const integerFormat = new Intl.NumberFormat('en-GH');
    // Format whole pesewas as a cedi amount without floating-point price calculations.
    const money = (pesewas) => {
        const fraction = pesewas % 100;
        return 'GH₵' + integerFormat.format((pesewas - fraction) / 100) + '.' + String(fraction).padStart(2, '0');
    };

    // Show the updated fee here. The server crosschecks it before the order is saved.
    function updateFulfilment() {
        const isDelivery = method.value === 'delivery';
        const isPickup = method.value === 'pickup';
        delivery.hidden = !isDelivery;
        delivery.disabled = !isDelivery;
        for (const field of [zone, destination, form.elements.city, form.elements.street]) {
            if (field) field.required = isDelivery;
        }
        if (pickup) pickup.hidden = !isPickup;
        let deliveryFee = null;
        if (isPickup) deliveryFee = 0;
        const selection = destination.selectedOptions[0];
        if (isDelivery && destination.value) deliveryFee = Number(selection.dataset.fee);
        fee.textContent = deliveryFee === null ? 'Calculated after selection' : money(deliveryFee);
        total.value = money(Number(form.dataset.subtotal) + (deliveryFee ?? 0));
        totalLabel.textContent = deliveryFee === null ? 'Total before delivery' : 'Total';
        note.textContent =
            deliveryFee === null
                ? 'Choose delivery or pickup to see your total.'
                : 'You’ll confirm this total on the next step.';
    }
    method.addEventListener('change', updateFulfilment);
    destination.addEventListener('change', updateFulfilment);
    if (location) {
        zone.addEventListener('change', () => {
            updateLocations();
            updateFulfilment();
        });
    }
    updateLocations();
    updateFulfilment();
}

document.querySelector('#checkout-errors')?.focus();
// Prevent repeated checkout submissions and restore buttons after browser navigation.
for (const checkout of document.querySelectorAll('.checkout-form,[data-checkout-final]')) {
    let submitting = false;
    const button = Array.from(checkout.elements).find((field) => field.type === 'submit');
    if (!button) continue;
    const text = button.textContent;
    checkout.addEventListener('submit', (event) => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        submitting = true;
        button.disabled = true;
        button.textContent = checkout.hasAttribute('data-checkout-final') ? 'Placing order…' : 'Reviewing…';
        checkout.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', () => {
        submitting = false;
        button.disabled = false;
        button.textContent = text;
        checkout.removeAttribute('aria-busy');
    });
}
