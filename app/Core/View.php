<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this core utility, helping write escape() and render()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Render PHP page templates and safely display text values.
final class View
{
    // Escape text before placing it in HTML.
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // Render a template inside the appropriate layout and adjust local asset and form URLs.
    public static function render(string $template, array $data = []): string
    {
        $path = dirname(__DIR__) . '/Views/' . $template . '.php';
        if (!preg_match('~^[a-zA-Z0-9_/-]+$~D', $template) || str_contains($template, '..') || !is_file($path)) {
            throw new \RuntimeException('View not found.');
        }
        $level = ob_get_level();
        ob_start();
        try {
            extract($data, EXTR_SKIP);
            require $path;
            $content = ob_get_clean();
            ob_start();
            require dirname(__DIR__) . '/Views/layouts/' . (!empty($adminLayout) ? 'admin' : 'base') . '.php';
            return AppUrl::html(ob_get_clean());
        } catch (\Throwable $error) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $error;
        }
    }
}
