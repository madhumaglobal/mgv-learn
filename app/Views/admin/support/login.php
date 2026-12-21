<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var string $pageTitle
 * @var string|null $pageSubtitle
 * @var array{name: string, url: string, email: string, phone: string, phoneTel: string, whatsappUrl: string, contactUrl: string, servicesUrl: string, portalLoginUrl: string, portalTicketsUrl: string} $vendor
 * @var list<array{slug: string, name: string, summary: string, action: string, href: string, icon: string}> $plans
 * @var list<array{slug: string, name: string, summary: string, url: string, icon: string}> $services
 * @var bool $isPro
 * @var bool $signedIn
 */
$oldEmail = esc((string) old('email', '', false), 'attr');
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<div class="mgv-support">
    <div class="row g-4 mb-4" id="connect-account">
        <div class="col-lg-7">
            <div class="mgv-card">
                <div class="mgv-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-person-lock me-2 text-primary" aria-hidden="true"></i>Sign in to create tickets</h2>
                </div>
                <div class="mgv-card__body">
                    <p class="text-muted-ink">Tickets belong to your <?= esc($vendor['name']) ?> account. After you sign in, you can request a service, open a ticket, and follow its progress here.</p>

                    <form method="post" action="<?= url_to('admin.support.connect') ?>" class="mb-4">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign in with <?= esc($vendor['name']) ?>
                        </button>
                    </form>

                    <p class="small text-muted-ink mb-3">Or sign in here with the verified login email on that account.</p>

                    <form method="post" action="<?= url_to('admin.support.login') ?>" novalidate>
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="support-login-email" class="form-label fw-medium">Madhuma Global login email</label>
                            <input type="email" id="support-login-email" name="email" maxlength="191" required
                                   value="<?= $oldEmail ?>" autocomplete="username"
                                   class="form-control<?= invalid_class('email') ?>">
                            <?= field_error('email') ?>
                        </div>
                        <?= view('partials/password_input', [
                            'name'         => 'password',
                            'label'        => 'Password',
                            'autocomplete' => 'current-password',
                        ]) ?>
                        <button type="submit" class="btn btn-outline-primary">Sign in</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="mgv-card h-100">
                <div class="mgv-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-info-circle me-2 text-primary" aria-hidden="true"></i>How tickets work</h2>
                </div>
                <div class="mgv-card__body">
                    <ol class="mgv-support-steps">
                        <li>
                            <strong>Sign in with your Madhuma Global account</strong>
                            <span>Use the same verified login email you use on madhumaglobal.com.</span>
                        </li>
                        <li>
                            <strong>Create a ticket</strong>
                            <span>Ask for product support, or request a service for this MGV Learn site.</span>
                        </li>
                        <li>
                            <strong>Follow the progress</strong>
                            <span>Replies and status updates stay on this Support page.</span>
                        </li>
                    </ol>
                    <a class="btn btn-outline-secondary w-100" href="<?= esc($vendor['portalLoginUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">
                        Open Madhuma Global login
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?= view('admin/support/_services', [
        'vendor'   => $vendor,
        'plans'    => $plans,
        'services' => $services,
        'isPro'    => $isPro,
        'signedIn' => $signedIn,
    ]) ?>
</div>
<?= $this->endSection() ?>
