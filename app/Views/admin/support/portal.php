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
                    <p class="text-muted-ink">Tickets belong to your <?= esc($vendor['name']) ?> account. Sign in on madhumaglobal.com, then create a ticket and follow its progress from that account.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-primary" href="<?= esc($vendor['portalLoginUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">
                            <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Sign in with <?= esc($vendor['name']) ?>
                        </a>
                        <a class="btn btn-outline-primary" href="<?= esc($vendor['portalTicketsUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">
                            Open my tickets
                        </a>
                    </div>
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
                            <span>Use the verified login email on madhumaglobal.com.</span>
                        </li>
                        <li>
                            <strong>Create a ticket</strong>
                            <span>Ask for product support, or request a service for this MGV Learn site.</span>
                        </li>
                        <li>
                            <strong>Follow the progress</strong>
                            <span>Replies and status updates stay on your Madhuma Global tickets.</span>
                        </li>
                    </ol>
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
