<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<h1 class="h4 fw-bold mb-1">Reset your password</h1>

<?php if ($mailConfigured): ?>
    <p class="text-secondary-ink small mb-4">
        Enter the email address for your account and we will send you a link to choose a new password.
    </p>

    <form method="post" action="<?= url_to('web.password.email') ?>" novalidate>
        <?= csrf_field() ?>

        <div class="mb-4">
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
                autofocus
            >
            <?= field_error('email') ?>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2">
            <i class="bi bi-envelope me-1" aria-hidden="true"></i>Send reset link
        </button>
    </form>
<?php else: ?>
    <div class="alert alert-info d-flex gap-2 small mt-3 mb-0" role="status">
        <i class="bi bi-info-circle-fill flex-shrink-0" aria-hidden="true"></i>
        <div>
            Password reset by email is not set up on this site yet.
            Please contact the site administrator to regain access to your account.
        </div>
    </div>
<?php endif; ?>

<p class="text-center small text-secondary-ink mt-4 mb-0">
    Remembered it? <a href="<?= url_to('web.login') ?>" class="fw-medium text-decoration-none">Back to sign in</a>
</p>
<?= $this->endSection() ?>
