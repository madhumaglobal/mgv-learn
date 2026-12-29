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
 * @var array{id: string, name: string, email: string|null} $account
 * @var list<array<string, mixed>> $tickets
 * @var string|null $loadError
 * @var \App\Services\VendorSupportService $support
 */
?>
<?= view('partials/page_header', [
    'pageTitle'    => $pageTitle,
    'pageSubtitle' => $pageSubtitle,
    'actionsHtml'  => '<a class="btn btn-primary" href="' . esc(url_to('admin.support.new'), 'attr') . '"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New ticket</a>',
]) ?>

<div class="mgv-support">
    <div class="mgv-support-account">
        <div class="d-flex align-items-center gap-3">
            <?= vendor_logo() ?>
            <div>
                <span class="mgv-support-contact__label">Signed in as</span>
                <strong><?= esc($account['name']) ?></strong>
                <?php if (! empty($account['email'])): ?>
                    <span class="text-muted-ink"><?= esc($account['email']) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <form method="post" action="<?= url_to('admin.support.logout') ?>" class="m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-secondary">Sign out</button>
        </form>
    </div>

    <?php if (is_string($loadError) && $loadError !== ''): ?>
        <div class="alert alert-warning" role="status"><?= esc($loadError) ?></div>
    <?php endif; ?>

    <?= view('admin/support/_services', [
        'vendor'   => $vendor,
        'plans'    => $plans,
        'services' => $services,
        'isPro'    => $isPro,
        'signedIn' => $signedIn,
    ]) ?>

    <div class="mgv-card">
        <div class="mgv-card__header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h6 fw-semibold mb-0"><i class="bi bi-ticket-detailed me-2 text-primary" aria-hidden="true"></i>Your tickets</h2>
            <a class="small text-decoration-none" href="<?= esc($vendor['portalTicketsUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">Open on website</a>
        </div>
        <div class="mgv-card__body p-0">
            <?php if ($tickets === []): ?>
                <div class="p-4">
                    <p class="mb-3 text-muted-ink">No tickets yet. Create one to get help or request a service.</p>
                    <a class="btn btn-primary" href="<?= url_to('admin.support.new') ?>">Create a ticket</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table mgv-table mb-0">
                        <thead>
                            <tr>
                                <th>Ticket</th>
                                <th>Status</th>
                                <th>Updated</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tickets as $ticket): ?>
                                <?php
                                $id      = (string) ($ticket['id'] ?? '');
                                $status  = (string) ($ticket['status'] ?? 'open');
                                $updated = isset($ticket['last_activity_at']) && is_string($ticket['last_activity_at'])
                                    ? $ticket['last_activity_at']
                                    : (isset($ticket['created_at']) && is_string($ticket['created_at']) ? $ticket['created_at'] : null);
                                ?>
                                <tr>
                                    <td>
                                        <a href="<?= url_to('admin.support.ticket', $id) ?>" class="fw-semibold text-decoration-none"><?= esc((string) ($ticket['subject'] ?? 'Ticket')) ?></a>
                                        <div class="small text-muted-ink font-monospace"><?= esc((string) ($ticket['reference'] ?? $id)) ?></div>
                                    </td>
                                    <td><span class="badge <?= esc($support->statusClass($status), 'attr') ?>"><?= esc($support->statusLabel($status)) ?></span></td>
                                    <td class="text-muted-ink"><?= $updated !== null ? esc(format_datetime($updated)) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
