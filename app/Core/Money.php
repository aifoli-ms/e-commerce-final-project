<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this core utility, helping write cedis(), pesewas(), displayPesewas(), and decimal()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Convert and display prices using whole pesewas to avoid rounding errors.
final class Money
{
    // Display an amount in pesewas using the Ghana cedi symbol.
    public static function cedis(int $pesewas): string
    {
        return 'GH₵' . substr(self::displayPesewas($pesewas), 4);
    }

    // Validate a decimal price and convert it to a whole number of pesewas.
    public static function pesewas(string $decimal): int
    {
        self::format($decimal);
        [$whole, $fraction] = explode('.', $decimal);
        return (int) $whole * 100 + (int) $fraction;
    }

    // Display whole pesewas as a formatted GHS amount.
    public static function displayPesewas(int $pesewas): string
    {
        [$whole, $fraction] = explode('.', self::decimal($pesewas));
        return 'GHS ' . preg_replace('/\\B(?=(\\d{3})+(?!\\d))/', ',', $whole) . '.' . $fraction;
    }

    // Convert whole pesewas to a decimal price with two places.
    public static function decimal(int $pesewas): string
    {
        if ($pesewas < 0) {
            throw new \InvalidArgumentException('Invalid monetary amount.');
        }
        return intdiv($pesewas, 100) . '.' . str_pad((string) ($pesewas % 100), 2, '0', STR_PAD_LEFT);
    }

    // Check and format a stored decimal price for display.
    public static function format(string $decimal): string
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $decimal, $m)) {
            throw new \InvalidArgumentException('Invalid stored monetary amount.');
        }
        return 'GHS ' . preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $m[1]) . '.' . $m[2];
    }
}
