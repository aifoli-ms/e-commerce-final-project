<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI assisted with 40% of this core utility, helping write send()
 *   and adding plain-language comments.
 *
 * My contribution:
 * - I wrote the remaining 60%, building on the semester lab helpers to
 *   provide the shared behaviour needed across Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Hold the page body, HTTP status, and headers sent to the browser.
final class Response
{
    public const CONTENT_SECURITY_POLICY = "default-src 'self'; style-src 'self'; img-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'";

    // Keep the response body, status, and any extra headers together.
    public function __construct(
        public readonly string $body,
        public readonly int $status = 200,
        public readonly array $headers = [],
    ) {}

    // Send the status and headers, then the page body unless this is a HEAD request.
    public function send(bool $head = false): void
    {
        http_response_code($this->status);
        foreach (
            array_merge(
                [
                    'Content-Type' => 'text/html; charset=UTF-8',
                    'X-Content-Type-Options' => 'nosniff',
                    'Referrer-Policy' => 'no-referrer',
                    'Content-Security-Policy' => self::CONTENT_SECURITY_POLICY,
                    'Cache-Control' => 'no-store',
                ],
                $this->headers,
            )
            as $name => $value
        ) {
            header($name . ': ' . (strtolower($name) === 'location' ? AppUrl::publicPath($value) : $value));
        }
        if (!$head) {
            echo $this->body;
        }
    }
}
