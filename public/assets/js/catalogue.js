'use strict';
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short 10-line progressive-enhancement script for catalogue sort and search focus.
 *
 * My contribution:
 * - I wrote this client-side helper for the Delish by Harness
 *   shop listing page.
 */

// Improve the catalogue sorting form and search-field focus.

const sorter = document.querySelector('.catalogue-sort');
// Submit the normal sorting form when the customer selects a new sort order.
if (sorter && typeof sorter.requestSubmit === 'function') {
    sorter.querySelector('.catalogue-sort-submit').hidden = true;
    sorter.elements.sort.addEventListener('change', () => sorter.requestSubmit());
}

const filters = document.querySelector('.catalogue-filter-panel');
// Focus the search input when the page was opened using its search link.
if (filters && location.hash === '#product-search' && filters.open) {
    filters.querySelector('#product-search').focus({ preventScroll: true });
}
