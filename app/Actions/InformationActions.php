<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the file, helping structure page() and track() and adding
 *   input checks, error responses, and plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65% based on the semester lab action handlers
 *   and adapted the page flows and form handling for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{Database, Response, View};
use App\Controllers\OrderController;
use App\Controllers\ContentController;
use App\Services\PaymentSettings;

// Show store information and handle order tracking requests.
final class InformationActions
{
    // Show the requested information page using published content where available.
    public function page(string $section): Response
    {
        $published = ContentController::published();
        // Only show legal policy pages when their content has been published.
        if (in_array($section, ['privacy', 'terms'], true) && !isset($published[$section])) {
            return new Response(
                View::render('errors/message', [
                    'title' => 'Page unavailable',
                    'message' => 'Find current shopping information in the help centre.',
                    'retryPath' => '/faq',
                    'retryLabel' => 'Browse help',
                ]),
                404,
            );
        }
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $zones = [];
        $locations = [];
        // Load current zones and locations for the delivery information page.
        if ($section === 'delivery' && $config['database']['name'] !== '') {
            $orders = new OrderController(Database::connect($config['database']));
            $zones = $orders->zones();
            $locations = $orders->locations();
        }
        return new Response(
            View::render('storefront/information', [
                'title' => $section === 'delivery' ? 'Delivery and pickup' : ContentController::SECTIONS[$section][0],
                'section' => $section,
                'entry' => $published[$section] ?? [],
                'pickup' => \App\Controllers\ContentController::pickup($config),
                'zones' => $zones,
                'locations' => $locations,
                'channels' => PaymentSettings::ready($config) ? PaymentSettings::load($config)['channels'] : [],
            ]),
        );
    }

    // Check the entered order reference and use the normal order-access checks.
    public function track(): Response
    {
        $input = $_GET['reference'] ?? null;
        $reference = is_string($input) ? strtoupper(trim($input)) : '';
        $status = $input === null ? 200 : 422;
        if (preg_match('/^DH-[A-F0-9]{24}$/D', $reference)) {
            // Reuse the normal order page so tracking does not bypass ownership checks.
            $result = (new CheckoutActions())->order($reference);
            if ($result->status !== 404) {
                return $result;
            }
            $status = 404;
        }
        return new Response(
            View::render('storefront/track', [
                'title' => 'Track your order',
                'reference' => substr($reference, 0, 60),
                'invalid' => $status === 422,
                'unavailable' => $status === 404,
            ]),
            $status,
        );
    }
}
