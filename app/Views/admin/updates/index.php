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
            <p class="text-muted-ink mb-2">A check runs once a day. Use the button below to look again now.</p>
            <p class="text-muted-ink mb-0">This site is running the current MGV Learn release.</p>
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
            <p class="mb-3">Update now saves a backup, installs <?= esc($availableUpdate['version']) ?>, and runs the database updates. If the update does not finish, the backup is restored.</p>
            <?php if ($availableUpdate['notes'] !== ''): ?>
                <p class="mgv-update-notes"><?= esc($availableUpdate['notes']) ?></p>
            <?php endif; ?>
            <p class="text-muted-ink mb-0">Your settings and uploaded files stay in place. The update can take a few minutes. Leave this page open until it finishes.</p>
        <?php endif; ?>
    </div>
    <div class="mgv-card__header border-top border-bottom-0 d-flex justify-content-end gap-2">
        <?php if ($availableUpdate !== null): ?>
            <form method="post" action="<?= url_to('admin.updates.install') ?>" class="m-0" onsubmit="return confirm('Update this site now? A backup is saved first.');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Update now
                </button>
            </form>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin.updates.check') ?>" class="m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-primary">
                <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Check again
            </button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
