<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This is a single-line custom exception class extending RuntimeException.
 *
 * My contribution:
 * - I defined this exception class to signal retryable
 *   database transactions in Delish by Harness.
 */
declare(strict_types=1);

namespace App\Core;

// Signal that a database operation should be retried after its transaction is rolled back.
final class RetryTransactionException extends \RuntimeException {}
