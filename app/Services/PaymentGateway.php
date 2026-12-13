<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a two-method interface declaring initialize() and verify().
 *
 * My contribution:
 * - I defined this interface to decouple the payment controller
 *   from the concrete Paystack client in Delish by Harness.
 */
declare(strict_types=1);

namespace App\Services;

// Define the operations a payment provider must offer to the payment controller.
interface PaymentGateway
{
    // Prepare a payment attempt and return the hosted checkout details.
    public function initialize(array $parameters): array;
    // Return the provider's current result for a transaction reference.
    public function verify(string $reference): array;
}
