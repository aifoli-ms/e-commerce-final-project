<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of this core utility, helping write load() and get()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 65%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Read configuration from environment values and private PHP constants.
final class Environment
{
    // Deliberately supports literal values only: no interpolation or shell execution.
    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', $line, $matches)) {
                throw new \RuntimeException('Invalid environment configuration.');
            }
            $value = trim($matches[2]);
            if (
                strlen($value) >= 2 &&
                (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))
            ) {
                $value = substr($value, 1, -1);
            }
            if (getenv($matches[1]) === false) {
                putenv($matches[1] . '=' . $value);
            }
        }
    }

    // Read an environment value, fall back to a matching PHP constant, then use the default.
    public static function get(string $name, string $default = ''): string
    {
        $value = getenv($name);
        if ($value !== false) {
            return $value;
        }
        $constant =
            [
                'DB_DATABASE' => 'DATABASE',
                'DB_HOST' => 'SERVER',
                'DB_USERNAME' => 'USERNAME',
                'DB_PASSWORD' => 'PASSWD',
            ][$name] ?? $name;
        return defined($constant) ? (string) constant($constant) : $default;
    }
}
