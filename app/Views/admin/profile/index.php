<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<form method="post" action="<?= url_to('admin.profile.update') ?>" class="mgv-card" style="max-width: 36rem;" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="mgv-card__body">
        <?= view('partials/profile_photo_field', ['currentUser' => $currentUser]) ?>

        <div class="mb-3">
            <label for="field-name" class="form-label fw-medium">Full name</label>
            <input type="text" id="field-name" name="name" maxlength="150" required autocomplete="name"
                   value="<?= esc((string) old('name', $currentUser['name'], false), 'attr') ?>"
                   class="form-control<?= invalid_class('name') ?>">
            <?= field_error('name') ?>
        </div>

        <div class="mb-0">
            <span class="form-label fw-medium d-block" id="profile-email-label">Email address</span>
            <p class="form-control-plaintext py-0 mb-0" aria-labelledby="profile-email-label"><?= esc((string) $currentUser['email']) ?></p>
            <div class="form-text">This address is used to sign in.</div>
        </div>
    </div>
    <div class="mgv-card__header border-top border-bottom-0 d-flex justify-content-end">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save profile
        </button>
    </div>
</form>
<?= $this->endSection() ?>
