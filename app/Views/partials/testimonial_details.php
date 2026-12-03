<?php
/**
 * Optional written details under a testimonial image or video.
 * Renders nothing when name, role, course, rating, and quote are all empty.
 *
 * @var array<string, mixed> $item
 * @var bool                 $compact
 * @var bool                 $courseAsBadge
 */
use App\Models\TestimonialModel;

$compact       = $compact ?? true;
$courseAsBadge = $courseAsBadge ?? false;

$authorName = trim((string) ($item['author_name'] ?? ''));
$authorRole = trim((string) ($item['author_role'] ?? ''));
$courseName = trim((string) ($item['course_name'] ?? ''));
$quote      = trim((string) ($item['quote'] ?? ''));
$isVideo    = ($item['media_type'] ?? '') === TestimonialModel::MEDIA_VIDEO;
$avatarUrl  = $isVideo && ! empty($item['image']) ? site_asset_url((string) $item['image']) : null;
$rating     = testimonial_rating($item);
$subtitle   = $courseAsBadge ? $authorRole : ($authorRole !== '' ? $authorRole : $courseName);
$showAuthor = $authorName !== '' || $subtitle !== '' || $avatarUrl !== null;
$showBadge  = $courseAsBadge && $courseName !== '';

if ($rating === null && $quote === '' && ! $showAuthor && ! $showBadge) {
    return;
}

$pad         = $compact ? 'p-3' : 'p-4';
$nameClass   = $compact ? 'fw-semibold small text-truncate' : 'fw-semibold text-truncate';
$quoteClass  = 'pankh-testimonial-card__quote' . ($compact ? ' small' : '') . ' mb-3 flex-grow-1';
$avatarSize  = $compact ? 32 : 40;
$avatarClass = 'pankh-testimonial-card__avatar' . ($compact ? ' pankh-testimonial-card__avatar--sm' : '') . ' flex-shrink-0';
$badgeMax    = $compact ? '9rem' : '12rem';
$authorPad   = $compact ? 'pt-2' : 'pt-3';
$hasAbove    = $rating !== null || $quote !== '' || $showBadge;
?>
<div class="pankh-testimonial-card__body d-flex flex-column flex-grow-1 <?= esc($pad, 'attr') ?>">
    <?php if ($rating !== null || $showBadge): ?>
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
            <?php if ($rating !== null): ?>
                <div class="text-warning small" aria-label="<?= esc((string) $rating, 'attr') ?> out of 5 stars">
                    <?php for ($s = 1; $s <= 5; $s++): ?>
                        <i class="bi <?= $s <= $rating ? 'bi-star-fill' : 'bi-star text-body-tertiary' ?>" aria-hidden="true"></i>
                    <?php endfor; ?>
                </div>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
            <?php if ($showBadge): ?>
                <span class="badge text-bg-light border text-body-secondary text-truncate" style="max-width: <?= esc($badgeMax, 'attr') ?>;">
                    <?= esc($courseName) ?>
                </span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($quote !== ''): ?>
        <blockquote class="<?= esc($quoteClass, 'attr') ?>">
            <?= nl2br(esc($quote)) ?>
        </blockquote>
    <?php elseif ($showAuthor): ?>
        <div class="flex-grow-1"></div>
    <?php endif; ?>

    <?php if ($showAuthor): ?>
        <div class="d-flex align-items-center gap-2 <?= $hasAbove ? esc($authorPad, 'attr') . ' border-top ' : '' ?>mt-auto">
            <?php if ($avatarUrl !== null): ?>
                <img src="<?= esc($avatarUrl, 'attr') ?>" alt=""
                     class="rounded-circle object-fit-cover flex-shrink-0"
                     width="<?= $avatarSize ?>" height="<?= $avatarSize ?>"
                     loading="lazy"
                     decoding="async">
            <?php elseif ($authorName !== ''): ?>
                <div class="<?= esc($avatarClass, 'attr') ?>" aria-hidden="true">
                    <?= esc(mb_strtoupper(mb_substr($authorName, 0, 1))) ?>
                </div>
            <?php endif; ?>
            <?php if ($authorName !== '' || $subtitle !== ''): ?>
                <div class="min-w-0">
                    <?php if ($authorName !== ''): ?>
                        <div class="<?= esc($nameClass, 'attr') ?>"><?= esc($authorName) ?></div>
                    <?php endif; ?>
                    <?php if ($subtitle !== ''): ?>
                        <div class="<?= $compact ? '' : 'small ' ?>text-body-secondary text-truncate"<?= $compact ? ' style="font-size: 0.78rem;"' : '' ?>>
                            <?= esc($subtitle) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
