<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * Guest checkout: creates a student account automatically when a new buyer
 * submits their details, or signs in an existing student account.
 *
 * @var array<string, mixed> $course
 * @var float                $amount
 * @var string               $currency
 * @var string               $gatewayLabel
 * @var bool                 $available
 * @var string               $contactUrl
 * @var string               $mode                register | login
 * @var bool                 $registrationEnabled
 */
$amountLabel = format_money($amount, $currency);
$slug        = (string) $course['slug'];
$initialMode = ($mode === 'login' || ! $registrationEnabled) ? 'login' : 'register';
?>
<section class="pankh-section">
    <div class="container">
        <nav aria-label="Breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= url_to('web.courses') ?>">Courses</a></li>
                <li class="breadcrumb-item"><a href="<?= url_to('web.courses.show', $slug) ?>"><?= esc($course['title']) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page">Checkout</li>
            </ol>
        </nav>

        <div class="mb-4">
            <h1 class="h3 fw-bold mb-1">Checkout</h1>
            <p class="text-secondary-ink mb-0">
                <?php if ($available): ?>
                    Enter your details to create your student account and pay securely with <?= esc($gatewayLabel) ?>, or sign in if you already have an account.
                <?php else: ?>
                    Review your course selection below.
                <?php endif; ?>
            </p>
        </div>

        <div class="row g-3 g-lg-4">
            <div class="col-lg-5 order-lg-2">
                <?= view('checkout/_summary', [
                    'course'      => $course,
                    'amountLabel' => $amountLabel,
                    'email'       => null,
                    'orderNumber' => null,
                ], ['saveData' => false]) ?>
            </div>

            <div class="col-lg-7 order-lg-1">
                <?php if (! $available): ?>
                    <div class="pankh-card">
                        <div class="pankh-card__body">
                            <div class="alert alert-warning small mb-3" role="status">
                                <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Online payments are not available right now.
                            </div>
                            <a href="<?= esc($contactUrl, 'attr') ?>" class="btn btn-outline-secondary w-100">Contact us to purchase</a>
                            <a href="<?= url_to('web.courses.show', $slug) ?>" class="btn btn-link w-100 mt-2 text-decoration-none">Back to course</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="pankh-card" x-data="{ mode: '<?= esc($initialMode, 'attr') ?>', busyRegister: false, busyLogin: false }">
                        <?php if ($registrationEnabled): ?>
                            <div class="pankh-card__header">
                                <div class="nav nav-pills nav-fill gap-2" role="tablist" aria-label="Checkout account option">
                                    <button
                                        type="button"
                                        class="nav-link<?= $initialMode === 'register' ? ' active' : '' ?>"
                                        :class="{ 'active': mode === 'register' }"
                                        @click="mode = 'register'"
                                        role="tab"
                                        :aria-selected="mode === 'register'"
                                        data-testid="tab-guest-register"
                                    >
                                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i>New student
                                    </button>
                                    <button
                                        type="button"
                                        class="nav-link<?= $initialMode === 'login' ? ' active' : '' ?>"
                                        :class="{ 'active': mode === 'login' }"
                                        @click="mode = 'login'"
                                        role="tab"
                                        :aria-selected="mode === 'login'"
                                        data-testid="tab-guest-login"
                                    >
                                        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Already have an account
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="pankh-card__body">
                            <?php if ($registrationEnabled): ?>
                                <div class="<?= $initialMode !== 'register' ? 'd-none' : '' ?>" :class="{ 'd-none': mode !== 'register' }" x-show="mode === 'register'">
                                    <p class="small text-secondary-ink mb-3">
                                        Your student account will be created automatically so you get instant access once payment is confirmed.
                                    </p>

                                    <form method="post" action="<?= url_to('web.checkout.start', $slug) ?>"
                                          @submit="if (busyRegister) { $event.preventDefault() } busyRegister = true" novalidate>
                                        <?= csrf_field() ?>

                                        <div class="mb-3">
                                            <label for="field-name" class="form-label fw-medium">Full name</label>
                                            <input
                                                type="text"
                                                id="field-name"
                                                name="name"
                                                value="<?= esc((string) old('name', '', false), 'attr') ?>"
                                                class="form-control<?= invalid_class('name') ?>"
                                                autocomplete="name"
                                                maxlength="150"
                                                required
                                            >
                                            <?= field_error('name') ?>
                                        </div>

                                        <div class="mb-3">
                                            <label for="field-email" class="form-label fw-medium">Email address</label>
                                            <input
                                                type="email"
                                                id="field-email"
                                                name="email"
                                                value="<?= esc((string) old('email', '', false), 'attr') ?>"
                                                class="form-control<?= invalid_class('email') ?>"
                                                autocomplete="email"
                                                maxlength="191"
                                                required
                                            >
                                            <?= field_error('email') ?>
                                        </div>

                                        <?= view('partials/password_input', [
                                            'name'         => 'password',
                                            'label'        => 'Create password',
                                            'autocomplete' => 'new-password',
                                            'help'         => 'At least 8 characters, including a letter and a number.',
                                        ]) ?>

                                        <button type="submit" class="btn btn-primary btn-lg w-100" :disabled="busyRegister" data-testid="guest-checkout-register">
                                            <span x-show="!busyRegister"><i class="bi bi-lock me-1" aria-hidden="true"></i>Pay <?= esc($amountLabel) ?></span>
                                            <span x-show="busyRegister" x-cloak><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Preparing secure payment…</span>
                                        </button>
                                    </form>

                                    <p class="text-center small text-secondary-ink mt-3 mb-0">
                                        Already have a student account?
                                        <a href="<?= url_to('web.checkout', $slug) ?>?mode=login" @click.prevent="mode = 'login'" class="fw-medium text-decoration-none">Sign in</a>
                                    </p>
                                </div>
                            <?php endif; ?>

                            <div class="<?= $initialMode !== 'login' ? 'd-none' : '' ?>" :class="{ 'd-none': mode !== 'login' }" x-show="mode === 'login'">
                                <?php if (! $registrationEnabled): ?>
                                    <div class="alert alert-info small mb-3" role="status">
                                        New account registration is currently closed. Sign in with an existing student account to purchase this course.
                                    </div>
                                <?php else: ?>
                                    <p class="small text-secondary-ink mb-3">
                                        Sign in to your existing student account to complete your purchase.
                                    </p>
                                <?php endif; ?>

                                <form method="post" action="<?= url_to('web.checkout.login', $slug) ?>"
                                      @submit="if (busyLogin) { $event.preventDefault() } busyLogin = true" novalidate>
                                    <?= csrf_field() ?>

                                    <div class="mb-3">
                                        <label for="field-login_email" class="form-label fw-medium">Email address</label>
                                        <input
                                            type="email"
                                            id="field-login_email"
                                            name="login_email"
                                            value="<?= esc((string) old('login_email', '', false), 'attr') ?>"
                                            class="form-control<?= invalid_class('login_email') ?>"
                                            autocomplete="username"
                                            maxlength="191"
                                            required
                                        >
                                        <?= field_error('login_email') ?>
                                    </div>

                                    <?= view('partials/password_input', [
                                        'name'         => 'login_password',
                                        'label'        => 'Password',
                                        'autocomplete' => 'current-password',
                                        'help'         => null,
                                    ]) ?>

                                    <div class="d-flex justify-content-end mb-3">
                                        <a href="<?= url_to('web.password.forgot') ?>" class="small text-decoration-none">Forgot your password?</a>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-lg w-100" :disabled="busyLogin" data-testid="guest-checkout-login">
                                        <span x-show="!busyLogin"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign in &amp; pay <?= esc($amountLabel) ?></span>
                                        <span x-show="busyLogin" x-cloak><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Signing in…</span>
                                    </button>
                                </form>

                                <?php if ($registrationEnabled): ?>
                                    <p class="text-center small text-secondary-ink mt-3 mb-0">
                                        New student?
                                        <a href="<?= url_to('web.checkout', $slug) ?>" @click.prevent="mode = 'register'" class="fw-medium text-decoration-none">Create account at checkout</a>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <ul class="list-unstyled small text-secondary-ink mt-3 pt-3 border-top mb-0 d-grid gap-1">
                                <li><i class="bi bi-shield-check text-success me-1" aria-hidden="true"></i>Payment handled by <?= esc($gatewayLabel) ?>. We never see your card details.</li>
                                <li><i class="bi bi-unlock me-1" aria-hidden="true"></i>Full course access as soon as your payment is confirmed.</li>
                            </ul>
                            <a href="<?= url_to('web.courses.show', $slug) ?>" class="btn btn-link w-100 mt-2 text-decoration-none">Back to course</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
