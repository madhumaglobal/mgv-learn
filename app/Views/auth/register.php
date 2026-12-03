<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<h1 class="h4 fw-bold mb-1">Create your account</h1>
<p class="text-secondary-ink small mb-4">Sign up as a student to start learning.</p>

<form method="post" action="<?= url_to('web.register.store') ?>" novalidate>
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="field-name" class="form-label fw-medium">Full name</label>
        <input
            type="text"
            id="field-name"
            name="name"
            value="<?= old('name') ?>"
            class="form-control<?= invalid_class('name') ?>"
            autocomplete="name"
            maxlength="150"
            required
            autofocus
        >
        <?= field_error('name') ?>
    </div>

    <div class="mb-3">
        <label for="field-email" class="form-label fw-medium">Email address</label>
        <input
            type="email"
            id="field-email"
            name="email"
            value="<?= old('email') ?>"
            class="form-control<?= invalid_class('email') ?>"
            autocomplete="email"
            maxlength="191"
            required
        >
        <?= field_error('email') ?>
    </div>

    <?= view('partials/password_input', [
        'name'         => 'password',
        'label'        => 'Password',
        'autocomplete' => 'new-password',
        'help'         => 'At least 8 characters, including a letter and a number.',
    ]) ?>

    <?= view('partials/password_input', [
        'name'         => 'password_confirm',
        'label'        => 'Confirm password',
        'autocomplete' => 'new-password',
        'help'         => null,
    ]) ?>

    <button type="submit" class="btn btn-primary w-100 py-2 mt-2">
        <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Create account
    </button>
</form>

<p class="text-center small text-secondary-ink mt-4 mb-0">
    Already have an account? <a href="<?= url_to('web.login') ?>" class="fw-medium text-decoration-none">Sign in</a>
</p>
<?= $this->endSection() ?>
