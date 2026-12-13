<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the file, helping structure index() and adding
 *   input checks, error responses, and plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65% based on the semester lab action handlers
 *   and adapted the page flows and form handling for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{Database, Response, View};
use App\Controllers\ReviewRecordsController;
use App\Controllers\CatalogueController;
use App\Services\PaymentSettings;

// Prepare the products and information shown on the home page.
final class HomeActions
{
    // Load the home page products, categories, reviews, and business information.
    public function index(): Response
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $categories = $featured = $collection = $reviews = [];
        if ($config['database']['name'] !== '') {
            $db = Database::connect($config['database']);
            $catalogue = new CatalogueController($db);
            $products = $catalogue->products();
            $categoriesByName = array_column($catalogue->categories(), null, 'name');
            // Build the home page category cards and choose an in-stock featured product for each.
            foreach (['Honey', 'Cereal', 'Coconut Oil'] as $name) {
                if (!isset($categoriesByName[$name])) {
                    continue;
                }
                $category = $categoriesByName[$name];
                foreach ($products as $product) {
                    if ($product['category_id'] !== $category['id']) {
                        continue;
                    }
                    if ($product['in_stock'] && !isset($featured[$name])) {
                        $featured[$name] = $product;
                    }
                    if ($product['image_url'] && !isset($category['image_url'])) {
                        $category['image_url'] = $product['image_url'];
                    }
                }
                $categories[] = $category;
            }
            // Use explicitly featured products when any have been chosen in product settings.
            $configured = array_filter($products, static function (array $product): bool {
                $details = json_decode($product['storefront_details'] ?? '{}', true);
                return !empty($details['featured']);
            });
            if ($configured) {
                $featured = array_slice($configured, 0, 4);
            }
            // Keep featured products out of the additional collection shown below them.
            $featuredIds = array_column($featured, 'id');
            $collection = array_filter(
                $products,
                static fn(array $product): bool => !in_array($product['id'], $featuredIds, true),
            );
            $reviews = (new ReviewRecordsController($db))->approved();
        }

        return new Response(
            View::render('storefront/home', [
                'title' => 'Delish by Harness | Honey, Cereals & Cooking Oils',
                'metaDescription' =>
                    'Explore honey, cereals, coconut oil and other pantry favourites from Delish by Harness, a Ghanaian food brand.',
                'homePage' => true,
                'categories' => $categories,
                'featured' => $featured,
                'collection' => array_slice($collection, 0, 4),
                'reviews' => $reviews,
                'pickupDetails' => \App\Controllers\ContentController::pickup($config),
                'paymentChannels' => PaymentSettings::ready($config) ? PaymentSettings::load($config)['channels'] : [],
            ]),
        );
    }
}
