<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this router script, helping structure the path
 *   allow-list, MIME checks, and local URL rewrite mappings.
 *
 * My contribution:
 * - I wrote the remaining 65% to mirror the Delish by Harness Apache action
 *   aliases when running with the PHP built-in development server.
 */
// Serve approved local assets and send development-server requests to the matching action scripts.

declare(strict_types=1);

// Development server only. Production Apache sends aliases straight to scripts.
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);
$public = dirname(__DIR__) . '/public';
$file = str_contains($path, "\0") ? false : realpath($public . $path);
// Serve a file directly only when it is an approved asset inside the public assets folder.
if (
    $file !== false && str_starts_with($file, $public . '/assets/') && is_file($file) &&
    in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['css', 'js', 'png', 'jpg', 'jpeg', 'webp', 'ico', 'woff2'], true)
) {
    return false;
}
// Run only a recognised public action script requested by its direct address.
if (preg_match('~^/actions/[a-z_]+_action\.php$~D', $path) && is_file($public . $path)) {
    require $public . $path;
    return;
}
if ($path === '/index.php') {
    require $public . '/index.php';
    return;
}
// Keep older page addresses working by mapping them to the new action scripts.
$aliases = [
    '/' => 'home_action.php',
    '/about' => 'about_action.php',
    '/contact' => 'contact_action.php',
    '/faq' => 'faq_action.php',
    '/delivery' => 'delivery_action.php',
    '/privacy' => 'privacy_action.php',
    '/terms' => 'terms_action.php',
    '/track-order' => 'track_order_action.php',
    '/shop' => 'catalogue_action.php',
    '/product' => 'product_action.php',
    '/login' => 'login_action.php',
    '/register' => 'register_action.php',
    '/account' => 'account_action.php',
    '/account/settings' => 'account_settings_action.php',
    '/logout' => 'logout_action.php',
    '/cart' => 'cart_action.php',
    '/checkout' => 'checkout_action.php',
    '/checkout/review' => 'checkout_review_action.php',
    '/order' => 'order_action.php',
    '/admin/login' => 'admin_login_action.php',
    '/admin' => 'admin_dashboard_action.php',
    '/admin/products' => 'admin_products_action.php',
    '/admin/categories' => 'admin_categories_action.php',
    '/admin/inventory' => 'admin_inventory_action.php',
    '/admin/delivery-zones' => 'admin_delivery_zones_action.php',
    '/admin/delivery-locations' => 'admin_delivery_locations_action.php',
    '/admin/payments' => 'admin_payments_action.php',
    '/admin/customers' => 'admin_customers_action.php',
    '/admin/reports' => 'admin_reports_action.php',
    '/admin/password' => 'admin_password_action.php',
    '/admin/settings' => 'admin_settings_action.php',
    '/admin/products/create' => 'admin_create_product_action.php',
    '/admin/inventory/history' => 'admin_inventory_history_action.php',
    '/admin/inventory/reservations' => 'admin_inventory_reservations_action.php',
    '/admin/inventory/adjustments' => 'admin_inventory_adjustments_action.php',
    '/admin/logout' => 'admin_logout_action.php',
    '/admin/save' => 'admin_save_action.php',
    '/admin/delete-category' => 'admin_delete_category_action.php',
    '/admin/delete-location' => 'admin_delete_location_action.php',
    '/admin/transition' => 'admin_transition_action.php',
    '/admin/moderate' => 'admin_moderate_action.php',
    '/admin/records' => 'admin_records_action.php',
    '/admin/edit' => 'admin_edit_action.php',
    '/admin/orders' => 'admin_orders_action.php',
    '/admin/order' => 'admin_order_action.php',
    '/admin/reviews' => 'admin_reviews_action.php',
    '/payments/start' => 'payment_start_action.php',
    '/payments/check' => 'payment_check_action.php',
    '/payments/callback' => 'payment_callback_action.php',
    '/payments/webhook' => 'payment_webhook_action.php',
    '/reviews/guest' => 'review_guest_action.php',
    '/reviews/proof' => 'review_proof_action.php',
    '/review' => 'review_action.php',
];
if (isset($aliases[$path])) {
    require $public . '/actions/' . $aliases[$path];
    return;
}
// Match product, category, and admin addresses that carry an ID or name in the path.
foreach ([
    ['~^/category/([a-z0-9-]{1,150})$~D', 'category_action.php', 'slug'],
    ['~^/product/([a-z0-9-]{1,160}-[1-9][0-9]{0,17})$~D', 'product_slug_action.php', 'slug'],
    ['~^/admin/products/([1-9][0-9]{0,17})/edit$~D', 'admin_edit_product_action.php', 'id'],
    ['~^/admin/products/([1-9][0-9]{0,17})/variants$~D', 'admin_product_variants_action.php', 'id'],
    ['~^/admin/orders/([1-9][0-9]{0,17})$~D', 'admin_order_detail_action.php', 'id'],
    ['~^/admin/customers/([1-9][0-9]{0,17})$~D', 'admin_customer_action.php', 'id'],
] as [$pattern, $script, $parameter]) {
    if (preg_match($pattern, $path, $matches)) {
        $_GET[$parameter] = $matches[1];
        require $public . '/actions/' . $script;
        return;
    }
}
// Use the normal page-not-found action for every unmatched address.
require $public . '/actions/not_found_action.php';
