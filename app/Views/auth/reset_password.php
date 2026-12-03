<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<h1 class="h4 fw-bold mb-1">Choose a new password</h1>
<p class="text-secondary-ink small mb-4">Your new password will replace the old one immediately.</p>

<form method="post" action="<?= esc($formAction, 'attr') ?>" novalidate>
    <?= csrf_field() ?>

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

    <button type="submit" class="btn btn-primary w-100 py-2 mt-2">
        <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Reset password
    </button>
</form>
<?= $this->endSection() ?>
