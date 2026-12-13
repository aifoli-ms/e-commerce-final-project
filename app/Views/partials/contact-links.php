<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a short HTML section outputting escaped phone, email, and social links.
 *
 * My contribution:
 * - I wrote this contact links section using the semester lab
 *   template structure for Delish by Harness.
 */
// Display the contact links available in the supplied business information.
 use App\Core\View; ?>
<?php if (!empty($contact['phone'])): ?><a href="tel:<?= View::escape($contact['phone']) ?>"><?= View::escape(
    $contact['phone'],
) ?></a><?php endif; ?>
<?php if (!empty($contact['whatsapp'])): ?><a href="https://wa.me/<?= View::escape(
    substr($contact['whatsapp'], 1),
) ?>">WhatsApp support</a><?php endif; ?>
<?php if (!empty($contact['email'])): ?><a href="mailto:<?= View::escape($contact['email']) ?>"><?= View::escape(
    $contact['email'],
) ?></a><?php endif; ?>
<?php if (!empty($contact['social_url'])): ?><a href="<?= View::escape(
    $contact['social_url'],
) ?>">Social media</a><?php endif; ?>
