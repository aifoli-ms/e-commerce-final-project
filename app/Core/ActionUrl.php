<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this core utility, helping write path()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Converts a known form destination to its public action script.
final class ActionUrl
{
    // Return the action script for a known destination, or keep the original path.
    public static function path(string $path): string
    {
        $targets = [
            '/' => '/actions/home_action.php',
            '/about' => '/actions/about_action.php',
            '/contact' => '/actions/contact_action.php',
            '/faq' => '/actions/faq_action.php',
            '/delivery' => '/actions/delivery_action.php',
            '/privacy' => '/actions/privacy_action.php',
            '/terms' => '/actions/terms_action.php',
            '/track-order' => '/actions/track_order_action.php',
            '/shop' => '/actions/catalogue_action.php',
            '/product' => '/actions/product_action.php',
            '/login' => '/actions/login_action.php',
            '/register' => '/actions/register_action.php',
            '/account' => '/actions/account_action.php',
            '/account/settings' => '/actions/account_settings_action.php',
            '/logout' => '/actions/logout_action.php',
            '/cart' => '/actions/cart_action.php',
            '/checkout' => '/actions/checkout_action.php',
            '/checkout/review' => '/actions/checkout_review_action.php',
            '/order' => '/actions/order_action.php',
            '/admin/login' => '/actions/admin_login_action.php',
            '/admin' => '/actions/admin_dashboard_action.php',
            '/admin/products' => '/actions/admin_products_action.php',
            '/admin/categories' => '/actions/admin_categories_action.php',
            '/admin/inventory' => '/actions/admin_inventory_action.php',
            '/admin/delivery-zones' => '/actions/admin_delivery_zones_action.php',
            '/admin/delivery-locations' => '/actions/admin_delivery_locations_action.php',
            '/admin/payments' => '/actions/admin_payments_action.php',
            '/admin/customers' => '/actions/admin_customers_action.php',
            '/admin/reports' => '/actions/admin_reports_action.php',
            '/admin/password' => '/actions/admin_password_action.php',
            '/admin/settings' => '/actions/admin_settings_action.php',
            '/admin/products/create' => '/actions/admin_create_product_action.php',
            '/admin/inventory/history' => '/actions/admin_inventory_history_action.php',
            '/admin/inventory/reservations' => '/actions/admin_inventory_reservations_action.php',
            '/admin/inventory/adjustments' => '/actions/admin_inventory_adjustments_action.php',
            '/admin/logout' => '/actions/admin_logout_action.php',
            '/admin/save' => '/actions/admin_save_action.php',
            '/admin/delete-category' => '/actions/admin_delete_category_action.php',
            '/admin/delete-location' => '/actions/admin_delete_location_action.php',
            '/admin/transition' => '/actions/admin_transition_action.php',
            '/admin/moderate' => '/actions/admin_moderate_action.php',
            '/admin/records' => '/actions/admin_records_action.php',
            '/admin/edit' => '/actions/admin_edit_action.php',
            '/admin/orders' => '/actions/admin_orders_action.php',
            '/admin/order' => '/actions/admin_order_action.php',
            '/admin/reviews' => '/actions/admin_reviews_action.php',
            '/payments/start' => '/actions/payment_start_action.php',
            '/payments/check' => '/actions/payment_check_action.php',
            '/payments/callback' => '/actions/payment_callback_action.php',
            '/payments/webhook' => '/actions/payment_webhook_action.php',
            '/reviews/guest' => '/actions/review_guest_action.php',
            '/reviews/proof' => '/actions/review_proof_action.php',
            '/review' => '/actions/review_action.php',
        ];
        return $targets[$path] ?? $path;
    }
}
