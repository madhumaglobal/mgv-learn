<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var string $pageTitle
 * @var string|null $pageSubtitle
 * @var string $installedVersion
 * @var array{version: string, url: string, notes: string}|null $availableUpdate
 */
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<div class="mgv-card" style="max-width: 42rem;">
    <div class="mgv-card__body">
        <?php if ($availableUpdate === null): ?>
            <p class="mb-2">Version <strong><?= esc($installedVersion) ?></strong> is the latest release.</p>
            <p class="text-muted-ink mb-0">A check runs once a day. Use the button below to look again now.</p>
        <?php else: ?>
            <div class="mgv-update-summary">
                <div class="mgv-update-summary__item mgv-update-summary__item--next">
                    <span>Ready to install</span>
                    <strong><?= esc($availableUpdate['version']) ?></strong>
                </div>
                <div class="mgv-update-summary__item">
                    <span>Currently installed</span>
                    <strong><?= esc($installedVersion) ?></strong>
                </div>
            </div>
            <p class="mb-3">Install <?= esc($availableUpdate['version']) ?> when you are ready. This notice stays in place until the installed version matches the release.</p>
            <?php if ($availableUpdate['notes'] !== ''): ?>
                <p class="mgv-update-notes"><?= esc($availableUpdate['notes']) ?></p>
            <?php endif; ?>
            <ol class="mb-0">
                <li>Back up the site files and the database.</li>
                <li>Copy the new release over this installation. Keep <code>.env</code> and <code>writable/uploads</code>.</li>
                <li>Apply any database steps included with the release.</li>
            </ol>
        <?php endif; ?>
    </div>
    <div class="mgv-card__header border-top border-bottom-0 d-flex justify-content-end">
        <form method="post" action="<?= url_to('admin.updates.check') ?>" class="m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-primary">
                <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Check again
            </button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
