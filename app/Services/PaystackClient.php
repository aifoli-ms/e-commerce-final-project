<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI helped implement initialize(), verify(), request(), and authorizationUrl() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 60%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

// Send payment initialization and verification requests to Paystack.
final class PaystackClient implements PaymentGateway
{
    public const CHECKOUT_HOST = 'checkout.paystack.com';

    // Check the provider key and store the optional transport supplied by PHP tests.
    public function __construct(private string $key, private ?\Closure $transport = null, string $mode = 'test')
    {
        if (
            !in_array($mode, ['test', 'live'], true) ||
            !preg_match('/^sk_' . $mode . '_[a-zA-Z0-9]{16,128}$/D', $key)
        ) {
            throw new \InvalidArgumentException('Paystack key does not match the payment mode.');
        }
    }

    // Ask Paystack to prepare a hosted checkout session.
    public function initialize(array $parameters): array
    {
        return $this->request('POST', '/transaction/initialize', $parameters);
    }

    // Ask Paystack for the current result of a transaction reference.
    public function verify(string $reference): array
    {
        return $this->request('GET', '/transaction/verify/' . rawurlencode($reference));
    }

    // Send an authenticated provider request and check the returned response.
    private function request(string $method, string $path, ?array $parameters = null): array
    {
        $body = $parameters === null ? '' : json_encode($parameters, JSON_THROW_ON_ERROR);
        if ($this->transport !== null) {
            [$status, $response] = ($this->transport)($method, 'https://api.paystack.co' . $path, $body, [
                'Authorization: Bearer ' . $this->key,
                'Content-Type: application/json',
            ]);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => $method,
                    'header' =>
                        'Authorization: Bearer ' .
                        $this->key .
                        "\r\nContent-Type: application/json\r\nAccept: application/json\r\n",
                    'content' => $body,
                    'timeout' => 12,
                    'ignore_errors' => true,
                    'follow_location' => 0,
                    'max_redirects' => 0,
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'crypto_method' =>
                        STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT |
                        (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0),
                ],
            ]);
            $response = @file_get_contents('https://api.paystack.co' . $path, false, $context, 0, 1048577);
            $status = 0;
            foreach ($http_response_header ?? [] as $header) {
                if (preg_match('~^HTTP/\S+ ([0-9]{3})~', $header, $match)) {
                    $status = (int) $match[1];
                }
            }
        }
        if (!is_string($response) || strlen($response) > 1048576 || $status < 200 || $status >= 300) {
            throw new ProviderException($status === 404 ? 'not_found' : 'unavailable');
        }
        try {
            $decoded = json_decode($response, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new ProviderException('invalid_response');
        }
        if (!is_array($decoded) || ($decoded['status'] ?? null) !== true || !is_array($decoded['data'] ?? null)) {
            throw new ProviderException('invalid_response');
        }
        return $decoded['data'];
    }

    // Accept only secure hosted checkout addresses on the approved Paystack host.
    public static function authorizationUrl(mixed $url): string
    {
        if (!is_string($url) || strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new ProviderException('invalid_redirect');
        }
        $parts = parse_url($url);
        if (
            ($parts['scheme'] ?? '') !== 'https' ||
            ($parts['host'] ?? '') !== self::CHECKOUT_HOST ||
            empty($parts['path']) ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['port']) ||
            isset($parts['fragment'])
        ) {
            throw new ProviderException('invalid_redirect');
        }
        return $url;
    }
}
