<?php
/**
 * Reusable MGV Learn brand mark (MG logo + wordmark).
 *
 * @var string $appName
 * @var string|null $brandHref
 * @var bool|null $inverse
 * @var string|null $badge
 */
$href    = $brandHref ?? route_to('web.home');
$inverse = $inverse ?? false;
$badge   = $badge ?? null;
$logoUrl = ! empty($siteLogoUrl) ? $siteLogoUrl : base_url('assets/brand/mg-logo.png');
?>
<a href="<?= esc($href) ?>" class="mgv-brand<?= $inverse ? ' mgv-brand--inverse' : '' ?>">
    <img src="<?= esc($logoUrl, 'attr') ?>" alt="" class="mgv-brand__logo">
    <span class="d-inline-flex align-items-center gap-2">
        <span><?= esc($appName) ?></span>
        <?php if (! empty($badge)): ?>
            <span class="badge rounded-pill <?= $inverse ? 'bg-primary bg-opacity-25 text-info' : 'text-bg-light border text-secondary' ?>" style="font-size: 0.6875rem; font-weight: 600;">
                <?= esc($badge) ?>
            </span>
        <?php endif; ?>
    </span>
</a>
