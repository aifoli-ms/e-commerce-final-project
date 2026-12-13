'use strict';
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI assisted with 30% of this script, helping with DOM event handling
 *   in setExpanded() and syncNavigation() and browser edge cases.
 *
 * My contribution:
 * - I wrote the remaining 70%, connecting these client-side behaviours to
 *   the Delish by Harness page markup and form actions.
 */

// Add keyboard and mobile controls to the storefront menus and admin sidebar.

// Close disclosure menus with Escape or a click outside the menu.
for (const menu of document.querySelectorAll('[data-menu-disclosure]')) {
    const toggle = menu.querySelector('summary');
    menu.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !menu.open) return;
        event.preventDefault();
        menu.open = false;
        toggle.focus();
    });
    document.addEventListener('click', (event) => {
        if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
}

const adminToggle = document.querySelector('[data-admin-menu]');
if (adminToggle) {
    const sidebar = document.getElementById(adminToggle.getAttribute('aria-controls'));
    const mobile = window.matchMedia('(max-width: 800px)');
    // Show or hide the admin sidebar and return focus to its button when needed.
    function setExpanded(expanded) {
        if (!expanded && sidebar.contains(document.activeElement)) adminToggle.focus();
        sidebar.hidden = !expanded;
        adminToggle.setAttribute('aria-expanded', String(expanded));
    }
    // Use a collapsible sidebar on small screens and keep it visible on wider screens.
    function syncNavigation() {
        if (mobile.matches) {
            adminToggle.hidden = false;
            setExpanded(false);
        } else {
            setExpanded(true);
            if (document.activeElement === adminToggle) sidebar.querySelector('a')?.focus();
            adminToggle.hidden = true;
        }
    }
    adminToggle.addEventListener('click', () => setExpanded(sidebar.hidden));
    sidebar.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !mobile.matches) return;
        event.preventDefault();
        setExpanded(false);
    });
    mobile.addEventListener('change', syncNavigation);
    syncNavigation();
}
