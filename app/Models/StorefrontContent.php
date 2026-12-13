<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped draft sections(), pickup(), published(), and save() and added defensive
 *   checks around prepared statements and return formatting.
 *
 * My contribution:
 * - My 70% contribution adapted the semester lab repository examples
 *   and defined the queries required by Delish by Harness.
 */
declare(strict_types=1);

namespace App\Models;

use App\Core\{Database, ErrorHandler};
use PDO;

// Manage draft and published text used on the storefront.
final class StorefrontContent
{
    public const SECTIONS = [
        'about' => [
            'About us',
            [
                'history' => 'Company background',
                'mission' => 'Mission',
                'vision' => 'Vision',
                'values' => 'Core values',
                'quality' => 'Product quality',
            ],
        ],
        'home' => ['Homepage', ['heading' => 'Hero heading', 'intro' => 'Hero description']],
        'business' => [
            'Business settings',
            [
                'pickup_mode' => 'Pickup mode (on, off or blank to use configuration)',
                'pickup_details' => 'Confirmed pickup location, hours and instructions',
                'announcement' => 'Storefront announcement',
            ],
        ],
        'contact' => [
            'Contact us',
            [
                'phone' => 'Phone',
                'whatsapp' => 'WhatsApp number',
                'email' => 'Support email',
                'address' => 'Business address',
            ],
        ],
        'faq' => ['Frequently asked questions', ['body' => 'Additional questions and answers']],
        'delivery' => ['Delivery and pickup policy', ['body' => 'Policy text', 'effective' => 'Effective date']],
        'privacy' => ['Privacy policy', ['body' => 'Policy text', 'effective' => 'Effective date']],
        'terms' => ['Terms and conditions', ['body' => 'Policy text', 'effective' => 'Effective date']],
    ];

    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}

    // Load saved content sections and index them by section name.
    public function sections(): array
    {
        return array_column($this->db->query('SELECT * FROM delish_storefront_content')->fetchAll(), null, 'section');
    }

    // Choose the published pickup instructions or fall back to app configuration.
    public static function pickup(array $config): string
    {
        $business = self::published()['business'] ?? [];
        return match ($business['pickup_mode'] ?? '') {
            'on' => $business['pickup_details'],
            'off' => '',
            default => $config['pickup_details'],
        };
    }

    // Load and reuse the published content during the current request.
    public static function published(): array
    {
        static $published = null;
        if ($published !== null) {
            return $published;
        }
        $published = [];
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        if ($config['database']['name'] === '') {
            return $published;
        }
        try {
            $db = Database::connect($config['database']);
            foreach (
                $db->query(
                    'SELECT section,published,published_at FROM delish_storefront_content WHERE published IS NOT NULL',
                )
                as $row
            ) {
                $published[$row['section']] = json_decode($row['published'], true, 512, JSON_THROW_ON_ERROR) + [
                    'published_at' => $row['published_at'],
                ];
            }
        } catch (\PDOException $error) {
            ErrorHandler::report($error);
        }
        return $published;
    }

    // Validate and save a draft, publish it, or remove its published version.
    public function save(string $section, array $input, string $action, int $actor): void
    {
        if (!isset(self::SECTIONS[$section]) || !in_array($action, ['draft', 'publish', 'unpublish'], true)) {
            throw new \InvalidArgumentException('Choose a valid section and action.');
        }
        $fields = [];
        foreach (self::SECTIONS[$section][1] as $key => $label) {
            $value = $input[$key] ?? '';
            if (
                !is_string($value) ||
                strlen($value) > 16000 ||
                !preg_match('//u', $value) ||
                preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)
            ) {
                throw new \InvalidArgumentException('Enter valid text for ' . $label . '.');
            }
            $fields[$key] = trim($value);
        }
        if ($action === 'publish') {
            $this->validatePublished($section, $fields);
        }

        $json = json_encode($fields, JSON_THROW_ON_ERROR);
        $this->db->beginTransaction();
        try {
            $records = new AdminRepository($this->db);
            if (($records->actor($actor, true)['role'] ?? null) !== 'admin') {
                throw new \DomainException('Administrator access required.');
            }
            if ($action === 'unpublish') {
                $query = $this->db->prepare(
                    'UPDATE delish_storefront_content SET published=NULL,published_at=NULL WHERE section=?',
                );
                $query->execute([$section]);
            } elseif ($action === 'publish') {
                $query = $this->db
                    ->prepare('INSERT INTO delish_storefront_content (section,draft,published,published_at) VALUES (?,?,?,UTC_TIMESTAMP())
                    ON DUPLICATE KEY UPDATE draft=?,published=?,published_at=UTC_TIMESTAMP()');
                $query->execute([$section, $json, $json, $json, $json]);
            } else {
                $query = $this->db->prepare(
                    'INSERT INTO delish_storefront_content (section,draft) VALUES (?,?) ON DUPLICATE KEY UPDATE draft=?',
                );
                $query->execute([$section, $json, $json]);
            }
            $records->audit($actor, $action, 'storefront_content', 0, ['section' => $section]);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    // Check the section-specific values before allowing content to be published.
    private function validatePublished(string $section, array $fields): void
    {
        if (!array_filter($fields)) {
            throw new \InvalidArgumentException('Enter confirmed content before publishing.');
        }
        if (isset($fields['effective'])) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $fields['effective']);
            if ($fields['body'] === '' || !$date || $date->format('Y-m-d') !== $fields['effective']) {
                throw new \InvalidArgumentException('Enter approved policy text and its effective date.');
            }
        }
        if ($section === 'faq') {
            foreach (preg_split('/\R\s*\R/', $fields['body']) as $entry) {
                $lines = preg_split('/\R/', $entry, 2);
                if (count($lines) !== 2 || trim($lines[0]) === '' || trim($lines[1]) === '') {
                    throw new \InvalidArgumentException(
                        'Put each FAQ question on its own line with the answer below it.',
                    );
                }
            }
        }
        if (
            $section === 'business' &&
            (!in_array($fields['pickup_mode'], ['', 'on', 'off'], true) ||
                strlen($fields['pickup_details']) > 2000 ||
                strlen($fields['announcement']) > 300 ||
                ($fields['pickup_mode'] === 'on' && $fields['pickup_details'] === ''))
        ) {
            throw new \InvalidArgumentException(
                'Use a valid pickup mode and confirmed pickup details when enabling pickup. Keep the announcement under 300 bytes.',
            );
        }
        if ($section !== 'contact') {
            return;
        }
        foreach (['phone', 'whatsapp'] as $key) {
            if ($fields[$key] !== '' && !preg_match('/^\+[1-9][0-9]{6,14}$/D', $fields[$key])) {
                throw new \InvalidArgumentException('Use an international number including + and country code.');
            }
        }
        if (
            $fields['email'] !== '' &&
            (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL) || str_contains($fields['email'], '?'))
        ) {
            throw new \InvalidArgumentException('Enter a valid support email.');
        }
    }
}
