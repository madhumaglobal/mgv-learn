<?php
/**
 * Upgrade strip for sites that are not on Pro. Dismissing it hides the strip for the rest of the day.
 */
$license = service('productProLicense');

if ($license->isPro()) {
    return;
}

$dismissal = new \App\Services\ProBannerDismissal();

if ($dismissal->isDismissedForToday()) {
    return;
}

$vendor = service('vendorSupport')->vendor();
?>
<div class="mgv-pro-banner" role="status">
    <div class="mgv-pro-banner__copy">
        <span class="mgv-pro-banner__mark" aria-hidden="true"><i class="bi bi-award"></i></span>
        <div>
            <p class="mgv-pro-banner__title">Upgrade to Pro</p>
            <p class="mgv-pro-banner__meta">This site is on the free MGV Learn edition. Core features stay available.</p>
        </div>
    </div>
    <div class="mgv-pro-banner__actions">
        <a class="btn btn-sm mgv-pro-banner__upgrade" href="<?= esc($vendor['proCheckoutUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">Upgrade to Pro</a>
        <a class="btn btn-sm mgv-pro-banner__setup" href="<?= url_to('admin.support.new') ?>?service=managed-setup">Request Setup</a>
        <a class="btn btn-sm mgv-pro-banner__quote" href="<?= url_to('admin.support.new') ?>?service=custom-quote">Request Quote</a>
        <a class="btn btn-sm mgv-pro-banner__license" href="<?= url_to('admin.license') ?>">I have a license</a>
    </div>
    <form method="post" action="<?= url_to('admin.pro-banner.dismiss') ?>" class="mgv-pro-banner__dismiss-form">
        <?= csrf_field() ?>
        <button type="submit" class="mgv-pro-banner__dismiss" aria-label="Dismiss">&times;</button>
    </form>
</div>
