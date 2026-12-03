<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<form method="post" action="<?= url_to('admin.password.update') ?>" class="mgv-card" style="max-width: 32rem;" novalidate>
    <?= csrf_field() ?>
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
<?= $this->endSection() ?>
