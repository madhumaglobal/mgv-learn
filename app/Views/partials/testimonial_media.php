<?php
/**
 * Media for one public testimonial: an uploaded video, an embedded
 * YouTube/Vimeo video, or a full image.
 *
 * @var array<string, mixed> $item
 */
use App\Libraries\VideoEmbed;
use App\Models\TestimonialModel;

$isVideo    = ($item['media_type'] ?? '') === TestimonialModel::MEDIA_VIDEO;
$isVertical = ($item['video_orientation'] ?? TestimonialModel::ORIENTATION_HORIZONTAL) === TestimonialModel::ORIENTATION_VERTICAL;
$fileUrl    = $isVideo ? testimonial_video_url($item['video_file'] ?? null) : null;
$embed      = $isVideo && $fileUrl === null ? VideoEmbed::parse((string) ($item['video_url'] ?? '')) : null;
$imageUrl   = ! $isVideo && ! empty($item['image']) ? site_asset_url((string) $item['image']) : null;
$mediaClass = $isVertical ? 'pankh-testimonial-card__media--vertical' : 'pankh-testimonial-card__media--horizontal';
$authorName = trim((string) ($item['author_name'] ?? ''));
$videoTitle = ($isVertical ? 'Vertical video testimonial' : 'Video testimonial') . ($authorName !== '' ? ' by ' . $authorName : '');
$imageAlt   = $authorName !== '' ? $authorName : 'Testimonial';
?>
<?php if ($fileUrl !== null): ?>
    <div class="pankh-testimonial-card__media <?= esc($mediaClass, 'attr') ?>">
        <video controls playsinline preload="metadata"<?= ! empty($item['image']) && site_asset_url((string) $item['image']) !== null ? ' poster="' . esc(site_asset_url((string) $item['image']), 'attr') . '"' : '' ?>>
            <source src="<?= esc($fileUrl, 'attr') ?>" type="<?= str_ends_with((string) $item['video_file'], '.webm') ? 'video/webm' : 'video/mp4' ?>">
        </video>
    </div>
<?php elseif ($embed !== null): ?>
    <div class="pankh-testimonial-card__media <?= esc($mediaClass, 'attr') ?>">
        <iframe
            src="<?= esc($embed['embedUrl'], 'attr') ?>"
            title="<?= esc($videoTitle, 'attr') ?>"
            loading="lazy"
            referrerpolicy="strict-origin-when-cross-origin"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen"
            allowfullscreen></iframe>
    </div>
<?php elseif ($imageUrl !== null): ?>
    <div class="pankh-testimonial-card__media--image">
        <img src="<?= esc($imageUrl, 'attr') ?>"
             alt="<?= esc($imageAlt, 'attr') ?>"
             loading="lazy"
             decoding="async">
    </div>
<?php endif; ?>
