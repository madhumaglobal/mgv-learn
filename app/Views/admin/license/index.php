<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var bool $isPro
 * @var string $prefix
 * @var string|null $expiresAt
 * @var array{name: string, proCheckoutUrl: string, productUrl: string} $vendor
 * @var bool $canEncrypt
 */
$oldKey = esc((string) old('license_key', '', false), 'attr');
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<div class="mgv-card">
    <div class="mgv-card__header d-flex align-items-center gap-2">
        <?= vendor_logo() ?>
        <h2 class="h6 fw-semibold mb-0"><?= $isPro ? 'Pro is active' : 'Activate Pro' ?></h2>
    </div>
    <div class="mgv-card__body">
        <?php if ($isPro): ?>
            <p class="mb-2">This site is on MGV Learn Pro<?= $prefix !== '' ? ' · ' . esc($prefix) : '' ?>.</p>
            <?php if (is_string($expiresAt) && $expiresAt !== ''): ?>
                <p class="text-muted-ink">License valid until <?= esc(format_datetime($expiresAt)) ?>.</p>
            <?php endif; ?>
            <form method="post" action="<?= url_to('admin.license.remove') ?>" class="mt-3">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-secondary">Remove license from this site</button>
            </form>
        <?php else: ?>
            <p class="text-muted-ink">Buy Pro on the checkout page, then paste the license key here. Free features keep working without a license.</p>
            <p><a href="<?= esc($vendor['proCheckoutUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">Open the Pro checkout</a></p>
            <?php if (! $canEncrypt): ?>
                <div class="alert alert-warning" role="status">Set encryption.key in .env before storing a license key.</div>
            <?php endif; ?>
            <form method="post" action="<?= url_to('admin.license.activate') ?>" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="license-key" class="form-label fw-medium">Pro license key</label>
                    <input type="text" id="license-key" name="license_key" maxlength="191" required
                           value="<?= $oldKey ?>" autocomplete="off"
                           class="form-control<?= invalid_class('license_key') ?>">
                    <?= field_error('license_key') ?>
                </div>
                <button type="submit" class="btn btn-primary"<?= $canEncrypt ? '' : ' disabled' ?>>Activate Pro</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
