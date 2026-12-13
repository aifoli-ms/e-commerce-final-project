<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI helped develop 40% of the code in this file.
 * - AI also added explanatory comments in plain language.
 *
 * My contribution:
 * - I developed the remaining 60% of the code for the catalogue features
 *   required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{CatalogueUrl, Database, ErrorHandler, Money, Response, View};
use App\Controllers\ReviewRecordsController;
use App\Controllers\OrderController;
use App\Controllers\CatalogueController;
use App\Services\PaymentSettings;

// Handle shop listings, product pages, search, and filters.
final class CatalogueActions
{
    // Show eight products on each listing page.
    private const PAGE_SIZE = 8;
    // List the sort options customers are allowed to choose.
    private const SORTS = [
        '' => 'Default (A–Z)',
        'price_asc' => 'Price: low to high',
        'price_desc' => 'Price: high to low',
        'newest' => 'Newest',
        'name_asc' => 'Alphabetical: A–Z',
        'name_desc' => 'Alphabetical: Z–A',
    ];

    // Connect to the database using the app settings.
    private function db(): \PDO
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return Database::connect($config['database']);
    }

    // Accept a positive number of up to 18 digits, or return null if it is invalid.
    private function id(mixed $value): ?int
    {
        return is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/D', $value) ? (int) $value : null;
    }

    // Show the main shop page.
    public function index(): Response
    {
        return $this->listing(null);
    }

    // Show products belonging to the category in the page address.
    public function category(string $slug): Response
    {
        return $this->listing($slug);
    }

    // Load products for the shop or a category using the selected filters.
    private function listing(?string $slug): Response
    {
        try {
            $filters = $this->filters();
            // Use the category from the page address, or from the query if none was supplied.
            $categoryParam = $slug ?? ($_GET['category'] ?? '');
            if (
                !is_string($categoryParam) ||
                ($categoryParam !== '' && !preg_match('/^[a-z0-9-]{1,150}$/D', $categoryParam))
            ) {
                throw new \InvalidArgumentException('Choose a valid category.');
            }
            $page = array_key_exists('page', $_GET) ? $this->id($_GET['page']) : 1;
            if ($page === null) {
                throw new \InvalidArgumentException('Choose a valid page number.');
            }
        } catch (\InvalidArgumentException $error) {
            return $this->invalid($error->getMessage());
        }

        try {
            $db = $this->db();
            $catalogue = new CatalogueController($db);
            $categories = $catalogue->categories();
        } catch (\PDOException $error) {
            return $this->unavailable($error, '/shop');
        }
        // Find the requested category using its name in the address or its ID.
        $selected = null;
        foreach ($categories as $category) {
            if ($category['slug'] === $categoryParam || (string) $category['id'] === $categoryParam) {
                $selected = $category;
            }
        }
        if ($categoryParam !== '' && !$selected && ($slug !== null || $this->id($categoryParam) === null)) {
            return new Response(
                View::render('errors/message', [
                    'title' => 'Category not found',
                    'message' => 'Browse the shop to see available categories.',
                    'retryPath' => '/shop',
                    'retryLabel' => 'Browse the shop',
                ]),
                404,
            );
        }

        $path = $selected ? '/category/' . $selected['slug'] : '/shop';
        $listingQuery = $filters;
        if (!$selected && $categoryParam !== '') {
            $listingQuery['category'] = $categoryParam;
        }
        // Put available products first when the main shop uses its default sort order.
        $shopDefault = $path === '/shop' && $filters['sort'] === '';
        $pageFilters = $shopDefault ? array_replace($filters, ['sort' => 'available_first']) : $filters;
        $sorts = $path === '/shop' ? ['' => 'Default (Available first)'] + self::SORTS : self::SORTS;
        try {
            $result = $catalogue->page(
                $selected ? (int) $selected['id'] : $this->id($categoryParam),
                $pageFilters,
                $page,
                self::PAGE_SIZE,
            );
            // Load ratings for the products on this page and sizes for the filter options.
            $ratings = (new ReviewRecordsController($db))->ratings(array_column($result['products'], 'id'));
            $sizes = $catalogue->sizes();
        } catch (\PDOException $error) {
            return $this->unavailable($error, CatalogueUrl::listing($path, $listingQuery));
        }

        // Prepare the page title, description, and main address for search engines.
        $listingTitle = $selected['label'] ?? 'Shop All';
        $description =
            $selected['description'] ?? '' ?:
            ($selected
                ? 'Browse Delish ' . strtolower($listingTitle) . ' and compare pack sizes, prices and availability.'
                : 'Browse Delish honey, cereals, oils and other pantry favourites. Compare pack sizes, prices and availability.');
        // Only add a page number to the address after the first page.
        $pageQuery = $result['page'] > 1 ? ['page' => $result['page']] : [];
        return new Response(
            View::render(
                'storefront/shop',
                $result + [
                    'title' => $listingTitle . ' | Delish by Harness',
                    'listingTitle' => $listingTitle,
                    'metaDescription' => $description,
                    'canonical' => CatalogueUrl::listing($path, $pageQuery),
                    'cataloguePage' => true,
                    'openCatalogueSearch' => ($_GET['search'] ?? null) === '1',
                    'categories' => $categories,
                    'navigationCategories' => array_filter(
                        $categories,
                        static fn(array $item): bool => in_array(
                            $item['label'],
                            ['Honey', 'Cereals', 'Coconut Oil'],
                            true,
                        ),
                    ),
                    'selected' => $selected,
                    'sizes' => $sizes,
                    'ratings' => $ratings,
                    'sorts' => $sorts,
                    'filters' => $filters,
                    'listingPath' => $path,
                    'listingQuery' => $listingQuery,
                    'listingReturn' => CatalogueUrl::listing($path, $listingQuery + $pageQuery),
                    'lastPage' => max(1, (int) ceil($result['total'] / self::PAGE_SIZE)),
                ],
            ),
        );
    }

    // Check the search, price, size, stock, and sorting options before using them.
    private function filters(): array
    {
        $values = [];
        foreach (
            ['q' => 400, 'size' => 400, 'min' => 13, 'max' => 13, 'stock' => 3, 'sort' => 12]
            as $key => $maxBytes
        ) {
            // Reject values that are too long, invalid text, or contain control characters.
            $raw = $_GET[$key] ?? '';
            if (
                !is_string($raw) ||
                strlen($raw) > $maxBytes ||
                !preg_match('//u', $raw) ||
                preg_match('/[\x00-\x1f\x7f]/', $raw)
            ) {
                throw new \InvalidArgumentException('Check the search and filter fields.');
            }
            $values[$key] = trim($raw);
        }
        // Check price inputs and give valid prices exactly two decimal places.
        foreach (['min', 'max'] as $key) {
            if ($values[$key] === '') {
                continue;
            }
            if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $values[$key], $parts)) {
                throw new \InvalidArgumentException('Enter a price with up to two decimal places.');
            }
            $values[$key] = $parts[1] . '.' . str_pad($parts[2] ?? '', 2, '0');
        }
        // Compare prices in pesewas to check that the minimum does not exceed the maximum.
        if (
            $values['min'] !== '' &&
            $values['max'] !== '' &&
            Money::pesewas($values['min']) > Money::pesewas($values['max'])
        ) {
            throw new \InvalidArgumentException('The minimum price must be at or below the maximum.');
        }
        if (!array_key_exists($values['sort'], self::SORTS) || !in_array($values['stock'], ['', 'in', 'out'], true)) {
            throw new \InvalidArgumentException('Choose a supported sort order and availability filter.');
        }
        return $values;
    }

    // Read the product ID from the end of its page address.
    public function slugProduct(string $slug): Response
    {
        return $this->showProduct(substr($slug, strrpos($slug, '-') + 1));
    }

    // Show the product requested through the id query value.
    public function product(): Response
    {
        return $this->showProduct($_GET['id'] ?? null);
    }

    // Load one product, its available sizes, reviews, and related products.
    private function showProduct(mixed $rawId): Response
    {
        $id = $this->id($rawId);
        if ($id === null) {
            return $this->invalid();
        }
        $reviewPage = isset($_GET['review_page']) ? $this->id($_GET['review_page']) : 1;
        if ($reviewPage === null) {
            return $this->invalid('Choose a valid review page.');
        }
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        try {
            $db = $this->db();
            $catalogue = new CatalogueController($db);
            $product = $catalogue->product($id);
        } catch (\PDOException $error) {
            return $this->unavailable($error, '/product?id=' . $id);
        }
        // If this product has been grouped under another product, redirect to that page.
        if ($product === null) {
            $destination = $catalogue->groupedDestination($id, $this->id($_GET['variant'] ?? null));
            if ($destination) {
                $query = ['back' => CatalogueUrl::returnPath($_GET['back'] ?? null)];
                if (isset($_GET['variant']) && $this->id($_GET['variant']) !== null) {
                    $query['variant'] = $this->id($_GET['variant']);
                }
                return new Response('', 302, [
                    'Location' => CatalogueUrl::listing(CatalogueUrl::product($destination), $query),
                ]);
            }
            return new Response(
                View::render('errors/message', [
                    'title' => 'Product not found',
                    'message' => 'This product is unavailable.',
                ]),
                404,
            );
        }
        // Use the requested size or pack option if it belongs to this product.
        $variant = null;
        if (isset($_GET['variant'])) {
            $variantId = $this->id($_GET['variant']);
            foreach ($product['variants'] as $item) {
                if ($variantId === (int) $item['id']) {
                    $variant = $item;
                }
            }
            if ($variant === null) {
                return $this->invalid();
            }
        } else {
            // Otherwise, choose the first option in stock, falling back to the first option.
            foreach ($product['variants'] as $item) {
                if ($item['stock_quantity'] > 0) {
                    $variant = $item;
                    break;
                }
            }
            $variant ??= $product['variants'][0] ?? null;
        }
        $canonical = CatalogueUrl::product($product);
        $returnPath = CatalogueUrl::returnPath($_GET['back'] ?? null);
        $productQuery = ['variant' => $variant['id'] ?? null, 'back' => $returnPath];
        try {
            $repository = new ReviewRecordsController($db);
            $distribution = $repository->distribution($id);
            $reviewCount = array_sum($distribution);
            // Show six reviews per page and keep the page number within the available pages.
            $reviewPageCount = max(1, (int) ceil($reviewCount / 6));
            $reviewPage = min($reviewPage, $reviewPageCount);
            $reviews = $repository->approved($id, $reviewPage, 6);
            $categories = array_column($catalogue->categories(), null, 'id');
            $related = $catalogue->related($id, (int) $product['category_id']);
            $zones = (new OrderController($db))->zones();
        } catch (\PDOException $error) {
            return $this->unavailable($error, CatalogueUrl::listing($canonical, $productQuery));
        }

        // Load sample reviews only when local review previews are enabled.
        $reviewPreviews = [];
        if ($config['local_review_previews']) {
            try {
                $reviewPreviews = $repository->localApproved($id);
            } catch (\PDOException $error) {
                // Local preview fixtures are optional; their absence must not hide real products.
                if (
                    (int) ($error->errorInfo[1] ?? 0) !== 1146 ||
                    !str_contains((string) ($error->errorInfo[2] ?? ''), 'delish_local_review_fixtures')
                ) {
                    return $this->unavailable($error, CatalogueUrl::listing($canonical, $productQuery));
                }
            }
        }
        // Use the sample reviews only when the product has no real reviews.
        $fixtureReviews = $reviewCount === 0 && $reviewPreviews !== [];
        if ($fixtureReviews) {
            $reviews = array_map(
                static fn(array $review): array => $review + [
                    'created_at' => $review['date'],
                    'fixture' => true,
                ],
                $reviewPreviews,
            );
            $distribution = array_count_values(array_column($reviews, 'rating'));
            $reviewCount = count($reviews);
        }

        return new Response(
            View::render('storefront/product', [
                'title' => $product['name'] . ' | Delish by Harness',
                'product' => $product,
                'variant' => $variant,
                'productPage' => true,
                'canonical' => $canonical,
                'returnPath' => $returnPath,
                'productQuery' => $productQuery,
                'productCategory' => $categories[$product['category_id']] ?? null,
                'navigationCategories' => array_filter(
                    $categories,
                    static fn(array $item): bool => in_array($item['label'], ['Honey', 'Cereals', 'Coconut Oil'], true),
                ),
                'reviews' => $reviews,
                'distribution' => $distribution,
                'reviewCount' => $reviewCount,
                'fixtureReviews' => $fixtureReviews,
                'reviewPage' => $reviewPage,
                'reviewPageCount' => $reviewPageCount,
                'related' => $related,
                'zones' => $zones,
                'pickupDetails' => \App\Controllers\ContentController::pickup($config),
                'paymentChannels' => PaymentSettings::ready($config) ? PaymentSettings::load($config)['channels'] : [],
            ]),
        );
    }

    // Show an error when the requested product, category, size, or filter is invalid.
    private function invalid(string $message = 'Please choose a valid product, category or size.'): Response
    {
        return new Response(
            View::render('errors/message', [
                'title' => 'Invalid selection',
                'message' => $message,
                'retryPath' => '/shop',
                'retryLabel' => 'Return to the shop',
            ]),
            400,
        );
    }

    // Record the database error and show a page with a retry link.
    private function unavailable(\PDOException $error, string $retryPath): Response
    {
        ErrorHandler::report($error);
        return new Response(
            View::render('errors/message', [
                'title' => 'Products unavailable',
                'message' => 'We could not load the product information. Please try again.',
                'retryPath' => $retryPath,
                'retryLabel' => 'Try again',
            ]),
            503,
        );
    }
}
