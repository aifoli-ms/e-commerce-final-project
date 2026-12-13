<?php
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI assisted with 50% of this core utility, helping write configure(), publicPath(), routeUri(), and html()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 50%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

/** Keeps internal links independent of the directory serving the application. */
// Keep local links working when the app is served from a subfolder.
final class AppUrl
{
    private static string $base = '';

    // Determine the public URL prefix from the running script or Apache context.
    public static function configure(string $scriptName, string $contextPrefix = ''): void
    {
        if ($contextPrefix !== '' && str_starts_with($contextPrefix, '/')) {
            self::$base = rtrim($contextPrefix, '/');
        } elseif (preg_match('~/actions/[a-z_]+_action\.php$~D', $scriptName)) {
            self::$base = rtrim(dirname(dirname($scriptName)), '/.');
        } else {
            self::$base = str_ends_with($scriptName, '/index.php') ? rtrim(dirname($scriptName), '/.') : '';
        }
    }

    // Add the deployment prefix to a local path without changing external URLs.
    public static function publicPath(string $path): string
    {
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $path;
        }
        return self::$base . $path;
    }

    // Remove the deployment prefix and the index.php alias from an incoming address.
    public static function routeUri(string $uri): string
    {
        if (
            self::$base !== '' &&
            ($uri === self::$base ||
                str_starts_with($uri, self::$base . '/') ||
                str_starts_with($uri, self::$base . '?'))
        ) {
            $uri = substr($uri, strlen(self::$base));
            $uri = $uri === '' || $uri[0] === '?' ? '/' . $uri : $uri;
        }
        return preg_replace('~^/index\.php(?=\?|$)~', '/', $uri);
    }

    // Add the deployment prefix to local HTML links, forms, and image sources.
    public static function html(string $html): string
    {
        // Only URL attributes are changed; hidden internal return paths stay route-relative.
        $html = preg_replace_callback(
            '~(\s(?:href|src|action|poster)\s*=\s*)(["\'])(/(?!/)[^"\']*)\2~i',
            static fn(array $match): string => $match[1] .
                $match[2] .
                View::escape(self::$base) .
                $match[3] .
                $match[2],
            $html,
        );
        // A picture source's srcset is a list of URLs, each with an optional descriptor.
        return preg_replace_callback(
            '~(\ssrcset\s*=\s*)(["\'])([^"\']*)\2~i',
            static function (array $attribute): string {
                $candidates = preg_replace_callback(
                    '~(^\s*|,\s*)(/(?!/)[^\s,]+)~',
                    static fn(array $candidate): string => $candidate[1] . View::escape(self::$base) . $candidate[2],
                    $attribute[3],
                );
                return $attribute[1] . $attribute[2] . $candidates . $attribute[2];
            },
            $html,
        );
    }
}
