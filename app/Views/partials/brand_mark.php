<?php
/**
 * Reusable Pankh LMS brand mark (feather/wing emblem + wordmark).
 *
 * @var string $appName
 * @var string|null $brandHref
 * @var bool|null $inverse
 * @var string|null $badge
 */
$href    = $brandHref ?? route_to('web.home');
$inverse = $inverse ?? false;
$badge   = $badge ?? null;
?>
<a href="<?= esc($href) ?>" class="pankh-brand<?= $inverse ? ' pankh-brand--inverse' : '' ?>">
    <?php if (! empty($siteLogoUrl)): ?>
        <img src="<?= esc($siteLogoUrl, 'attr') ?>" alt="<?= esc($appName, 'attr') ?>" class="pankh-brand__logo">
    <?php else: ?>
        <span class="pankh-brand__icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"/>
                <line x1="16" y1="8" x2="2" y2="22"/>
                <line x1="17.5" y1="15" x2="9" y2="15"/>
            </svg>
        </span>
    <?php endif; ?>
    <span class="d-inline-flex align-items-center gap-2">
        <span><?= esc($appName) ?></span>
        <?php if (! empty($badge)): ?>
            <span class="badge rounded-pill <?= $inverse ? 'bg-primary bg-opacity-25 text-info' : 'text-bg-light border text-secondary' ?>" style="font-size: 0.6875rem; font-weight: 600;">
                <?= esc($badge) ?>
            </span>
        <?php endif; ?>
    </span>
</a>
