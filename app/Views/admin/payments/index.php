<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $payments
 * @var \CodeIgniter\Pager\Pager    $pager
 * @var string                     $search
 * @var string                     $status
 * @var string                     $gatewayLabel
 * @var array<string, mixed>       $gatewayState Never contains secret values
 * @var string                     $webhookUrl
 * @var list<string>               $events
 */
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>

<div class="pankh-card mb-4" data-testid="gateway-status">
    <div class="pankh-card__header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h2 class="h6 fw-semibold mb-0">Payment gateway settings</h2>
            <div class="small text-muted-ink">Configured via <code>.env</code> (takes precedence) or <a href="<?= url_to('admin.settings') ?>#settings-commerce">Settings &rarr; Commerce</a>. Secret values are never displayed.</div>
        </div>
        <?php if ($gatewayState['configured']): ?>
            <span class="badge rounded-pill text-bg-success fw-medium"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Checkout enabled</span>
        <?php else: ?>
            <span class="badge rounded-pill text-bg-danger fw-medium"><i class="bi bi-x me-1" aria-hidden="true"></i>Checkout disabled</span>
        <?php endif; ?>
    </div>
    <div class="pankh-card__body">
        <div class="row g-3 small">
            <div class="col-sm-6 col-xl-2">
                <div class="text-muted-ink fw-medium">Gateway</div>
                <div class="fw-semibold"><?= esc($gatewayLabel) ?></div>
            </div>
            <div class="col-sm-6 col-xl-2">
                <div class="text-muted-ink fw-medium">Mode</div>
                <div><?= $gatewayState['mode'] === 'live'
                    ? '<span class="badge text-bg-primary">Live</span>'
                    : ($gatewayState['mode'] === 'test' ? '<span class="badge text-bg-warning">Test</span>' : '<span class="badge text-bg-danger">Invalid</span>') ?></div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="text-muted-ink fw-medium">Key ID (public)</div>
                <div class="font-monospace text-break"><?= esc($gatewayState['public_key'] ?? 'Not set') ?></div>
            </div>
            <div class="col-sm-6 col-xl-2">
                <div class="text-muted-ink fw-medium">Key secret</div>
                <div><?= $gatewayState['secret_set'] ? '<i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>Set' : '<i class="bi bi-x-circle-fill text-danger me-1" aria-hidden="true"></i>Not set' ?></div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="text-muted-ink fw-medium">Webhook configuration</div>
                <div><?= $gatewayState['webhook_secret_set'] ? '<i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>Secret set' : '<i class="bi bi-x-circle-fill text-danger me-1" aria-hidden="true"></i>Not set' ?></div>
            </div>
            <div class="col-xl-6">
                <div class="text-muted-ink fw-medium">Webhook URL</div>
                <code class="text-break user-select-all"><?= esc($webhookUrl) ?></code>
            </div>
            <div class="col-xl-6">
                <div class="text-muted-ink fw-medium">Webhook events</div>
                <div><?= esc(implode(', ', $events)) ?></div>
            </div>
        </div>
        <?php if ($gatewayState['issues'] !== []): ?>
            <ul class="small text-danger mt-3 mb-0 ps-3">
                <?php foreach ($gatewayState['issues'] as $issue): ?>
                    <li><?= esc($issue) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<form method="get" action="<?= url_to('admin.payments') ?>" class="d-flex flex-wrap gap-2 mb-3" role="search">
    <label for="payment-search" class="visually-hidden">Search payments</label>
    <input type="search" id="payment-search" name="q" value="<?= esc($search, 'attr') ?>" maxlength="100"
           placeholder="Order number, payment ID, gateway order ID, email" class="form-control" style="max-width: 380px;">
    <label for="payment-status" class="visually-hidden">Status</label>
    <select id="payment-status" name="status" class="form-select" style="max-width: 180px;">
        <option value="">All statuses</option>
        <?php foreach (\App\Models\PaymentModel::STATUSES as $option): ?>
            <option value="<?= esc($option, 'attr') ?>"<?= $status === $option ? ' selected' : '' ?>><?= esc(ucfirst($option)) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search me-1" aria-hidden="true"></i>Filter</button>
</form>

<?php if ($payments === []): ?>
    <?= view('partials/empty_state', $search !== '' || $status !== '' ? [
        'icon'  => 'bi-search',
        'title' => 'No payments match your filters',
        'text'  => 'Try a different order number, payment ID, or status.',
    ] : [
        'icon'  => 'bi-credit-card',
        'title' => 'No payments yet',
        'text'  => 'Payments are recorded here when a student starts checkout for a paid course.',
    ], ['saveData' => false]) ?>
<?php else: ?>
    <div class="pankh-card">
        <div class="table-responsive">
            <table class="table pankh-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Gateway IDs</th>
                        <th scope="col">Order</th>
                        <th scope="col">Customer</th>
                        <th scope="col" class="text-end">Amount</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-nowrap">Paid at</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td class="small">
                                <div class="font-monospace text-nowrap"><?= esc($payment['transaction_id'] ?? 'No attempt yet') ?></div>
                                <?php if (! empty($payment['gateway_order_id'])): ?>
                                    <div class="font-monospace text-muted-ink text-nowrap"><?= esc($payment['gateway_order_id']) ?></div>
                                <?php endif; ?>
                                <div class="text-muted-ink text-capitalize"><?= esc(str_replace('_', ' ', $payment['payment_gateway'])) ?></div>
                            </td>
                            <td class="small font-monospace text-nowrap"><?= esc($payment['order_number']) ?></td>
                            <td>
                                <div class="fw-medium"><?= esc($payment['customer_name']) ?></div>
                                <div class="small text-muted-ink"><?= esc($payment['customer_email']) ?></div>
                            </td>
                            <td class="text-end text-nowrap"><?= esc(format_money($payment['amount'], $payment['currency'])) ?></td>
                            <td>
                                <?= status_badge($payment['status']) ?>
                                <?php if ((int) $payment['signature_verified'] === 1): ?>
                                    <div class="small text-success mt-1"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Signature verified</div>
                                <?php endif; ?>
                            </td>
                            <td class="small text-nowrap"><?= esc(format_datetime($payment['paid_at'])) ?></td>
                            <td class="text-end">
                                <a href="<?= url_to('admin.payments.show', (int) $payment['id']) ?>" class="btn btn-sm btn-outline-secondary text-nowrap">Details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pager->getPageCount() > 1): ?>
        <div class="mt-4"><?= $pager->links('default', 'bootstrap') ?></div>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
