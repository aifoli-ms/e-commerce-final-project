<?php
/*
 * AI Contribution: 0%
 * Independent Contribution: 100%
 *
 * AI-assisted sections:
 * - None. This file is a single-line entry point forwarding to actions/home_action.php.
 *
 * My contribution:
 * - I wrote this entry point following the semester lab layout
 *   for Delish by Harness.
 */
declare(strict_types=1);

// The home page has its own action; other forms use public/actions/ directly.
require __DIR__ . '/actions/home_action.php';
