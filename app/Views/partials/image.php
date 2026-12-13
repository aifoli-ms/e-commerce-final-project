<?php
/*
 * AI Contribution: 50%
 * Independent Contribution: 50%
 *
 * AI-assisted sections:
 * - AI assisted with 50% of the image template, helping organize the
 *   markup structure, safe output escaping, and inline comments.
 *
 * My contribution:
 * - I built the remaining 50% of this page section by adapting the semester
 *   lab HTML templates and tailoring content for Delish by Harness.
 */
// Display an approved local image, use available WebP sizes, or show a placeholder.

use App\Core\View;

// Only operator-supplied local assets.
$imageRoot = dirname(__DIR__, 3) . '/public';
$asset =
    is_string($image ?? null) &&
    preg_match('~^/assets/images/[a-zA-Z0-9_/-]+\.(?:png|jpe?g|webp)$~D', $image) &&
    !str_contains($image, '..') &&
    is_file($imageRoot . $image)
        ? $image
        : null;
$dimensions = $asset ? @getimagesize($imageRoot . $asset) : false;
?>
<?php if ($asset && $dimensions): ?>
<?php
$webp = preg_replace('/\.(png|jpe?g)$/D', '.webp', $asset);
$small = substr($webp, 0, -5) . '-480.webp';
$fullWebp = $webp !== $asset && is_file($imageRoot . $webp) ? @getimagesize($imageRoot . $webp) : false;
$webpSet = $fullWebp && is_file($imageRoot . $small) ? $small . ' 480w, ' . $webp . ' ' . $fullWebp[0] . 'w' : $webp;
$sizes = $imageSizes ?? '(max-width: 479px) 92vw, (max-width: 850px) 46vw, 390px';
?>
    <?php if ($fullWebp): ?>
<picture>
    <source type="image/webp" srcset="<?= View::escape($webpSet) ?>" sizes="<?= View::escape($sizes) ?>">
    <?php endif; ?>
<img src="<?= View::escape($asset) ?>" alt="<?= View::escape(
    $imageName,
) ?>" width="<?= (int) $dimensions[0] ?>" height="<?= (int) $dimensions[1] ?>" <?= !empty($priorityImage)
    ? 'fetchpriority="high"'
    : 'loading="lazy"' ?> decoding="async">
    <?php if ($fullWebp): ?></picture><?php endif; ?>
<?php else: ?>
    <div class="image-placeholder"><span>Delish by Harness</span><small>Photo unavailable</small></div>
<?php endif; ?>
