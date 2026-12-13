<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped write sections(), pickup(), published(), and save() and standardized the
 *   validation checks and explanatory comments across the class.
 *
 * My contribution:
 * - I developed the remaining 70% by adapting the semester lab controller
 *   structure and defining the business rules for Delish by Harness.
 */
declare(strict_types=1);

namespace App\Controllers;

// Provides model operations to action scripts without handling HTTP requests.
final class ContentController
{
    private \App\Models\StorefrontContent $model;

    public const SECTIONS = \App\Models\StorefrontContent::SECTIONS;

    // Create the model used by this controller.
    public function __construct(\PDO $db)
    {
        $this->model = new \App\Models\StorefrontContent($db);
    }

    // Load saved content sections and index them by section name.
    public function sections(): array
    {
        return $this->model->sections();
    }

    // Choose the published pickup instructions or fall back to app configuration.
    public static function pickup(array $config): string
    {
        return \App\Models\StorefrontContent::pickup($config);
    }

    // Load and reuse the published content during the current request.
    public static function published(): array
    {
        return \App\Models\StorefrontContent::published();
    }

    // Validate and save a draft, publish it, or remove its published version.
    public function save(string $section, array $input, string $action, int $actor): void
    {
        $this->model->save($section, $input, $action, $actor);
    }
}
