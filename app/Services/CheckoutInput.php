<?php
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI helped implement values() and validate() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 50%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

use App\Controllers\AccountController;

// Prepare and validate the customer and fulfilment details entered at checkout.
final class CheckoutInput
{
    public const FIELDS = [
        'name',
        'first_name',
        'last_name',
        'email',
        'phone',
        'method',
        'zone',
        'location',
        'address',
        'city',
        'street',
        'building',
        'gps',
        'landmark',
        'instructions',
    ];

    // Keep valid text fields, trim them, and supply empty values for missing inputs.
    public static function values(array $input): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $value = $input[$field] ?? '';
            $values[$field] =
                is_string($value) && strlen($value) <= 4000 && preg_match('//u', $value) ? trim($value) : '';
        }
        return $values;
    }

    // Check contact details and the fields required for delivery or pickup.
    public static function validate(array $input): array
    {
        $values = self::values($input);
        $errors = [];
        foreach ($input as $key => $value) {
            if (
                in_array($key, self::FIELDS, true) &&
                (!is_string($value) ||
                    strlen($value) > 4000 ||
                    !preg_match('//u', $value) ||
                    preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value))
            ) {
                $errors[$key] = 'Enter a valid value.';
            }
        }
        if (array_key_exists('first_name', $input) || array_key_exists('last_name', $input)) {
            foreach (['first_name' => 'first name', 'last_name' => 'last name'] as $key => $label) {
                if ($values[$key] === '' || strlen($values[$key]) > 99) {
                    $errors[$key] = 'Enter your ' . $label . ' (up to 99 bytes).';
                }
            }
            $values['name'] = trim($values['first_name'] . ' ' . $values['last_name']);
        } elseif ($values['name'] === '' || strlen($values['name']) > 200) {
            $errors['name'] = 'Enter your full name.';
        }
        try {
            $values['email'] = AccountController::email($values['email']);
        } catch (\InvalidArgumentException) {
            $errors['email'] = 'Enter a valid email address.';
        }
        $phone = preg_replace('/[ ()-]/', '', $values['phone']);
        if (!preg_match('/^(?:0[235][0-9]{8}|(?:\+233|233)[235][0-9]{8})$/D', $phone)) {
            $errors['phone'] = 'Enter a Ghana phone number, such as 024 123 4567 or +233 24 123 4567.';
        } else {
            $values['phone'] = str_starts_with($phone, '0') ? '+233' . substr($phone, 1) : '+' . ltrim($phone, '+');
        }
        if (!in_array($values['method'], ['delivery', 'pickup'], true)) {
            $errors['method'] = 'Choose delivery or pickup.';
        }
        if ($values['method'] === 'delivery') {
            if (
                array_key_exists('zone', $input) &&
                !preg_match('/^(?:location-)?[1-9][0-9]{0,17}$/D', $values['zone'])
            ) {
                $errors['zone'] = 'Choose a delivery zone.';
            }
            if (
                (array_key_exists('location', $input) || !array_key_exists('zone', $input)) &&
                !preg_match('/^[1-9][0-9]{0,17}$/D', $values['location'])
            ) {
                $errors['location'] = 'Choose a city or town.';
            }
            if (array_key_exists('street', $input)) {
                if ($values['street'] === '' || strlen($values['street']) > 200) {
                    $errors['street'] = 'Enter your street or area.';
                }
                if (
                    !array_key_exists('location', $input) &&
                    ($values['city'] === '' || strlen($values['city']) > 200)
                ) {
                    $errors['city'] = 'Enter your city or town.';
                }
                if ($values['gps'] !== '' && !preg_match('/^[A-Za-z]{2}-[0-9]{3,4}-[0-9]{4}$/D', $values['gps'])) {
                    $errors['gps'] = 'Use the digital address format GA-123-4567.';
                }
                $parts = [];
                foreach (
                    [
                        'city' => 'City/town',
                        'street' => 'Street/area',
                        'building' => 'Building',
                        'gps' => 'GhanaPost GPS',
                        'landmark' => 'Landmark',
                        'instructions' => 'Instructions',
                    ]
                    as $key => $label
                ) {
                    if ($values[$key] !== '' && ($key !== 'city' || !isset($input['zone'], $input['location']))) {
                        $parts[] = $label . ': ' . $values[$key];
                    }
                }
                $values['address'] = implode("\n", $parts);
            }
            if ($values['address'] === '' || strlen($values['address']) > 2000) {
                $errors['address'] = 'Enter a delivery address of up to 2000 bytes in total.';
            }
        } else {
            $values['zone'] = $values['location'] = $values['address'] = '';
        }
        return ['values' => $values, 'errors' => $errors];
    }
}
