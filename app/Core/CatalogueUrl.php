<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this core utility, helping write slug(), product(), listing(), and returnPath()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Build product and listing addresses and check safe shopping return paths.
final class CatalogueUrl
{
    // Turn a product or category name into a short URL-friendly name.
    public static function slug(string $name): string
    {
        return trim(substr(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), 0, 120), '-');
    }

    // Build a product address from its configured name and database ID.
    public static function product(array $product): string
    {
        $details = json_decode($product['storefront_details'] ?? '{}', true);
        $name = $details['slug'] ?? $product['name'];
        return '/product/' . (self::slug($name) ?: 'item') . '-' . $product['id'];
    }

    // Add nonempty query values to a page address.
    public static function listing(string $path, array $query = []): string
    {
        $query = array_filter($query, static fn($value): bool => $value !== '' && $value !== null);
        return $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
    }

    // Accept only recognised shop and category return addresses.
    public static function returnPath(mixed $path): ?string
    {
        if (!is_string($path) || strlen($path) > 3500) {
            return null;
        }
        return preg_match('~^/(?:shop|category/[a-z0-9-]{1,150})(?:\?[a-zA-Z0-9_.%=&-]+)?$~D', $path) ? $path : null;
    }

    // Accept only recognised shop, category, or product return addresses.
    public static function cartReturnPath(mixed $path): ?string
    {
        $catalogue = self::returnPath($path);
        if ($catalogue !== null) {
            return $catalogue;
        }
        if (!is_string($path) || strlen($path) > 12000) {
            return null;
        }
        return preg_match('~^/product/[a-z0-9-]{1,160}-[1-9][0-9]{0,17}(?:\?[a-zA-Z0-9_.%=&-]+)?$~D', $path)
            ? $path
            : null;
    }
}
