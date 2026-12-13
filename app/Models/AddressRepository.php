<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with parameter binding, query helpers, and methods such as
 *   forUser(), change(), and validated(), as well as inline comments.
 *
 * My contribution:
 * - I wrote the remaining 65% based on the semester lab database models,
 *   adapting the SQL queries and table columns for the Delish schema.
 */
declare(strict_types=1);

namespace App\Models;

use App\Controllers\AccountController;
use PDO;

// Manage saved delivery addresses belonging to customers.
final class AddressRepository
{
    public const FIELDS = [
        'first_name' => ['Recipient first name', 100],
        'last_name' => ['Recipient last name', 100],
        'phone' => ['Recipient phone', 32],
        'region' => ['Region', 200],
        'city' => ['City or town', 200],
        'street' => ['Street or area', 200],
        'building' => ['Building', 200],
        'gps' => ['GhanaPost GPS', 20],
        'landmark' => ['Landmark', 200],
        'instructions' => ['Delivery instructions', 600],
    ];

    // Keep the database connection used by this class.
    public function __construct(private PDO $db) {}

    // Load the saved addresses for one customer, with the default address first.
    public function forUser(int $user): array
    {
        $query = $this->db->prepare(
            'SELECT * FROM delish_customer_addresses WHERE user_id=? ORDER BY is_default DESC,id',
        );
        $query->execute([$user]);
        return $query->fetchAll();
    }

    // Validate and apply a customer address change inside a database transaction.
    public function change(int $user, array $input): void
    {
        $action = $input['action'] ?? '';
        $rawId = $input['address_id'] ?? '';
        $id = is_string($rawId) && preg_match('/^[1-9][0-9]{0,17}$/D', $rawId) ? (int) $rawId : null;
        if (
            !in_array($action, ['save', 'delete', 'default'], true) ||
            ($rawId !== '' && $id === null) ||
            ($action !== 'save' && $id === null)
        ) {
            throw new \InvalidArgumentException('Choose a valid address.');
        }

        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id FROM delish_users WHERE id=? FOR UPDATE');
            $lock->execute([$user]);
            if (!$lock->fetchColumn()) {
                throw new \InvalidArgumentException('Please sign in again.');
            }
            $addresses = array_column($this->forUser($user), null, 'id');
            if ($id !== null && !isset($addresses[$id])) {
                throw new \InvalidArgumentException('Address unavailable.');
            }
            if ($action === 'delete') {
                $this->db
                    ->prepare('DELETE FROM delish_customer_addresses WHERE id=? AND user_id=?')
                    ->execute([$id, $user]);
            } elseif ($action === 'default') {
                $this->db
                    ->prepare('UPDATE delish_customer_addresses SET is_default=0 WHERE user_id=? AND is_default=1')
                    ->execute([$user]);
                $this->db
                    ->prepare('UPDATE delish_customer_addresses SET is_default=1 WHERE user_id=? AND id=?')
                    ->execute([$user, $id]);
            } else {
                $values = $this->validated($input);
                $columns = array_keys(self::FIELDS);
                if ($id === null) {
                    if (count($addresses) >= 20) {
                        throw new \InvalidArgumentException('You can save up to 20 addresses.');
                    }
                    $marks = implode(',', array_fill(0, count($columns), '?'));
                    $query = $this->db->prepare(
                        'INSERT INTO delish_customer_addresses (user_id,is_default,' .
                            implode(',', $columns) .
                            ") VALUES (?,?,$marks)",
                    );
                    $query->execute([$user, $addresses ? 0 : 1, ...$values]);
                } else {
                    $sets = implode('=?,', $columns) . '=?';
                    $this->db
                        ->prepare("UPDATE delish_customer_addresses SET $sets WHERE user_id=? AND id=?")
                        ->execute([...$values, $user, $id]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    // Check the submitted address fields and prepare them for saving.
    private function validated(array $input): array
    {
        $values = [];
        foreach (self::FIELDS as $field => [$label, $max]) {
            $value = $input[$field] ?? '';
            if (
                !is_string($value) ||
                strlen(trim($value)) > $max ||
                !preg_match('//u', $value) ||
                preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value) ||
                ($value === '' &&
                    in_array($field, ['first_name', 'last_name', 'phone', 'region', 'city', 'street'], true))
            ) {
                throw new \InvalidArgumentException('Enter a valid ' . strtolower($label) . '.');
            }
            $values[$field] = trim($value);
        }
        foreach (['first_name', 'last_name', 'phone', 'region', 'city', 'street'] as $field) {
            if ($values[$field] === '') {
                throw new \InvalidArgumentException(self::FIELDS[$field][0] . ' is required.');
            }
        }
        $values['phone'] = AccountController::phone($values['phone']);
        if ($values['gps'] !== '' && !preg_match('/^[A-Z]{2}-[0-9]{3,4}-[0-9]{4}$/iD', $values['gps'])) {
            throw new \InvalidArgumentException('Use a digital address such as GA-123-4567.');
        }
        return array_values($values);
    }
}
