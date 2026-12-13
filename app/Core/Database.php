<?php
/*
 * AI Contribution: 45%
 * Independent Contribution: 55%
 *
 * AI-assisted sections:
 * - AI assisted with 45% of this core utility, helping write connect()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 55%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

use PDO;

// Create a configured database connection for the application.
final class Database
{
    // Validate the connection settings, connect to MySQL, and use UTC for database dates.
    public static function connect(array $config): PDO
    {
        foreach (['host', 'name', 'port'] as $key) {
            if (!is_string($config[$key] ?? null) || !preg_match('/^[a-zA-Z0-9_.:-]+$/D', $config[$key])) {
                throw new \RuntimeException('Database configuration is incomplete or invalid.');
            }
        }
        if (!ctype_digit($config['port']) || (int) $config['port'] < 1 || (int) $config['port'] > 65535) {
            throw new \RuntimeException('Invalid database port.');
        }
        $pdo = new PDO(
            'mysql:host=' .
                $config['host'] .
                ';port=' .
                $config['port'] .
                ';dbname=' .
                $config['name'] .
                ';charset=utf8mb4',
            $config['username'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ],
        );
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        if (
            stripos($version, 'MariaDB') !== false ||
            !preg_match('/^(\d+\.\d+\.\d+)/', $version, $match) ||
            version_compare($match[1], '8.0.16', '<')
        ) {
            throw new \RuntimeException('MySQL 8.0.16 or newer is required.');
        }
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }
}
