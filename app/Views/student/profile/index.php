<?= $this->extend('layouts/student') ?>

<?= $this->section('content') ?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<div class="row g-3 g-lg-4">
    <div class="col-lg-7">
        <form method="post" action="<?= url_to('student.profile.update') ?>" class="mgv-card mb-4" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div class="mgv-card__header">
                <h2 class="h6 fw-semibold mb-0">Account details</h2>
            </div>
            <div class="mgv-card__body">
                <?= view('partials/profile_photo_field', ['currentUser' => $currentUser]) ?>

                <div class="mb-3">
                    <label for="field-name" class="form-label fw-medium">Full name</label>
                    <input type="text" id="field-name" name="name" maxlength="150" required autocomplete="name"
                           value="<?= esc((string) old('name', $currentUser['name'], false), 'attr') ?>"
                           class="form-control<?= invalid_class('name') ?>">
                    <?= field_error('name') ?>
                </div>

                <div class="mb-3">
                    <label for="field-email" class="form-label fw-medium">Email address</label>
                    <input type="email" id="field-email" name="email" maxlength="191" required autocomplete="email"
                           value="<?= esc((string) old('email', $currentUser['email'], false), 'attr') ?>"
                           class="form-control<?= invalid_class('email') ?>">
                    <?= field_error('email') ?>
                </div>

                <div class="mb-1">
                    <label for="field-email_password" class="form-label fw-medium">Current password</label>
                    <input type="password" id="field-email_password" name="email_password" autocomplete="current-password"
                           class="form-control<?= invalid_class('email_password') ?>">
                    <div class="form-text">Required only when changing your email address.</div>
                    <?= field_error('email_password') ?>
                </div>
            </div>
            <div class="mgv-card__header border-top border-bottom-0 d-flex justify-content-end">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save changes
                </button>
            </div>
        </form>

        <form method="post" action="<?= url_to('student.profile.password') ?>" class="mgv-card" id="password" novalidate>
            <?= csrf_field() ?>
            <div class="mgv-card__header">
                <h2 class="h6 fw-semibold mb-0">Change password</h2>
            </div>
            <div class="mgv-card__body">
                <?= view('partials/password_input', [
                    'name'         => 'current_password',
                    'label'        => 'Current password',
                    'autocomplete' => 'current-password',
                    'help'         => null,
                ]) ?>
                <?= view('partials/password_input', [
                    'name'         => 'password',
                    'label'        => 'New password',
                    'autocomplete' => 'new-password',
                    'help'         => 'At least 8 characters, including a letter and a number.',
                ]) ?>
                <?= view('partials/password_input', [
                    'name'         => 'password_confirm',
                    'label'        => 'Confirm new password',
                    'autocomplete' => 'new-password',
                    'help'         => null,
                ]) ?>
            </div>
            <div class="mgv-card__header border-top border-bottom-0 d-flex justify-content-end">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Update password
                </button>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="mgv-card">
            <div class="mgv-card__header">
                <h2 class="h6 fw-semibold mb-0">Account</h2>
            </div>
            <div class="mgv-card__body">
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted-ink fw-medium">Account type</dt>
                    <dd class="col-7 text-capitalize"><?= esc((string) $currentUser['role']) ?></dd>

                    <dt class="col-5 text-muted-ink fw-medium">Status</dt>
                    <dd class="col-7"><?= status_badge((string) $currentUser['status']) ?></dd>

                    <dt class="col-5 text-muted-ink fw-medium">Member since</dt>
                    <dd class="col-7 mb-0"><?= esc(format_datetime($currentUser['created_at'] ?? null, 'M j, Y')) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
