<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<?php $isAdmin = $portal === 'admin'; ?>

<h1 class="h4 fw-bold mb-1"><?= $isAdmin ? 'Admin sign in' : 'Sign in to your account' ?></h1>
<p class="text-secondary-ink small mb-4">
    <?= $isAdmin ? 'Administrator access only.' : 'Continue your learning where you left off.' ?>
</p>

<form method="post" action="<?= esc($formAction, 'attr') ?>" novalidate>
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="field-email" class="form-label fw-medium">Email address</label>
        <input
            type="email"
            id="field-email"
            name="email"
            value="<?= old('email') ?>"
            class="form-control<?= invalid_class('email') ?>"
            autocomplete="username"
            maxlength="191"
            required
            autofocus
        >
        <?= field_error('email') ?>
    </div>

    <?= view('partials/password_input', [
        'name'         => 'password',
        'label'        => 'Password',
        'autocomplete' => 'current-password',
        'help'         => null,
    ]) ?>

    <div class="d-flex justify-content-end mb-4">
        <a href="<?= url_to('web.password.forgot') ?>" class="small text-decoration-none">Forgot your password?</a>
    </div>

    <button type="submit" class="btn btn-primary w-100 py-2">
        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign in
    </button>
</form>

<?php if ($registrationEnabled): ?>
    <p class="text-center small text-secondary-ink mt-4 mb-0">
        New here? <a href="<?= url_to('web.register') ?>" class="fw-medium text-decoration-none">Create an account</a>
    </p>
<?php endif; ?>
<?= $this->endSection() ?>
