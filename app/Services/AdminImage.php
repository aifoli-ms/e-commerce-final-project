<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI helped implement store() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 70%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

// Validate uploaded product images before storing them in the public image folder.
final class AdminImage
{
    // Check the upload size, format, and dimensions, then save it with a random filename.
    public static function store(?array $upload): ?string
    {
        if ($upload === null || ($upload['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $temp = $upload['tmp_name'] ?? null;
        if (
            ($upload['error'] ?? null) !== UPLOAD_ERR_OK ||
            !is_string($temp) ||
            !is_uploaded_file($temp) ||
            filesize($temp) > 5 * 1024 * 1024
        ) {
            throw new \InvalidArgumentException('Choose an image up to 5 MB.');
        }
        $name = $upload['name'] ?? '';
        if (
            !is_string($name) ||
            !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)
        ) {
            throw new \InvalidArgumentException('Upload a JPEG, PNG or WebP image.');
        }
        $image = @getimagesize($temp);
        $extension = $image
            ? match ($image[2]) {
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_WEBP => 'webp',
                default => null,
            }
            : null;
        if (!$extension || $image[0] < 1 || $image[1] < 1 || $image[0] > 6000 || $image[1] > 6000) {
            throw new \InvalidArgumentException('Upload a JPEG, PNG or WebP image up to 6000 pixels on each side.');
        }
        $path = '/assets/images/upload-' . bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($temp, dirname(__DIR__, 2) . '/public' . $path)) {
            throw new \RuntimeException('Product image storage is unavailable.');
        }
        return $path;
    }
}
