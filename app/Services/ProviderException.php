<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a small exception class storing a safe failure reason code.
 *
 * My contribution:
 * - I wrote this exception class so payment provider failures
 *   report safe reason codes without exposing raw responses in Delish by Harness.
 */
declare(strict_types=1);

namespace App\Services;

// Represent an unavailable or invalid provider response using a safe reason code.
final class ProviderException extends \RuntimeException
{
    // Keep a safe provider-failure reason without exposing a raw response.
    public function __construct(public readonly string $reason = 'unavailable')
    {
        parent::__construct('Payment provider request could not be completed.');
    }
}
