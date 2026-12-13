<?php
/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI helped implement load() and ready() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 65%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

// Validate payment configuration before the app opens or verifies payments.
final class PaymentSettings
{
    // Check the provider key, channels, callback address, and stock-hold duration.
    public static function load(array $config): array
    {
        $mode = $config['paystack']['mode'] ?? 'test';
        $key = $config['paystack']['secret_key'];
        if (
            !in_array($mode, ['test', 'live'], true) ||
            !preg_match('/^sk_' . $mode . '_[a-zA-Z0-9]{16,128}$/D', $key)
        ) {
            throw new \InvalidArgumentException('Configure a Paystack secret key matching the payment mode.');
        }
        $channels = array_values(
            array_unique(array_filter(array_map('trim', explode(',', $config['paystack']['channels'])))),
        );
        if (!$channels || array_diff($channels, ['card', 'mobile_money'])) {
            throw new \InvalidArgumentException('Configure only merchant-confirmed card/mobile_money channels.');
        }
        $origin = rtrim($config['url'], '/');
        $url = parse_url($origin);
        if (
            !$url ||
            !filter_var($origin, FILTER_VALIDATE_URL) ||
            isset($url['user'], $url['pass']) ||
            isset($url['user']) ||
            isset($url['query']) ||
            isset($url['fragment']) ||
            !preg_match('#^(/[a-zA-Z0-9_.~%/-]+)?$#D', $url['path'] ?? '') ||
            str_contains($url['path'] ?? '', '..')
        ) {
            throw new \InvalidArgumentException('Configure a valid application origin.');
        }
        $secure = ($url['scheme'] ?? '') === 'https';
        $liveHttp =
            $mode === 'live' &&
            ($url['scheme'] ?? '') === 'http' &&
            ($config['paystack']['allow_http_live'] ?? false) === true;
        if ($mode === 'live' && ($config['environment'] !== 'production' || (!$secure && !$liveHttp))) {
            throw new \InvalidArgumentException(
                'Live payments require production with HTTPS or the explicit HTTP live setting.',
            );
        }
        $local =
            in_array($config['environment'], ['local', 'test'], true) &&
            ($url['scheme'] ?? '') === 'http' &&
            in_array($url['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true);
        $httpTestDemo =
            in_array($config['environment'], ['local', 'test'], true) &&
            ($url['scheme'] ?? '') === 'http' &&
            ($config['paystack']['allow_http_test'] ?? false) === true;
        if (!$secure && !$local && !$httpTestDemo && !$liveHttp) {
            throw new \InvalidArgumentException(
                'Payment callbacks require HTTPS unless HTTP is explicitly enabled for a non-production test demo.',
            );
        }
        $webhook = $config['paystack']['webhook_secret'];
        if ($webhook !== '' && !preg_match('/^whsec_[a-zA-Z0-9_-]{8,256}$/D', $webhook)) {
            throw new \InvalidArgumentException('Invalid webhook signing configuration.');
        }
        $minutes = filter_var($config['paystack']['reservation_minutes'] ?? '30', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 5, 'max_range' => 120],
        ]);
        if ($minutes === false) {
            throw new \InvalidArgumentException('Set payment reservation duration between 5 and 120 minutes.');
        }
        return [
            'mode' => $mode,
            'secret_key' => $key,
            'channels' => $channels,
            'callback_url' => $origin . '/payments/callback',
            'webhook_secret' => $webhook,
            'reservation_minutes' => $minutes,
        ];
    }

    // Return whether payment configuration passes validation.
    public static function ready(array $config): bool
    {
        try {
            self::load($config);
            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
