<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>       $payment
 * @var array<string, mixed>       $metadata      Safe subset stored from the gateway
 * @var array<string, mixed>       $order
 * @var array<string, mixed>|null  $customer
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $orderPayments
 * @var list<array<string, mixed>> $webhookEvents
 */
$back = '<a href="' . url_to('admin.payments') . '" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All payments</a>';
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $back], ['saveData' => false]) ?>

<div class="row g-3 g-lg-4">
    <div class="col-lg-7">
        <div class="pankh-card mb-4">
            <div class="pankh-card__header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-semibold mb-0">Payment</h2>
                <?= status_badge($payment['status']) ?>
            </div>
            <div class="pankh-card__body">
                <dl class="row small mb-0">
                    <dt class="col-sm-4 text-muted-ink fw-medium">Gateway</dt>
                    <dd class="col-sm-8 text-capitalize"><?= esc(str_replace('_', ' ', $payment['payment_gateway'])) ?></dd>
                    <dt class="col-sm-4 text-muted-ink fw-medium">Gateway payment ID</dt>
                    <dd class="col-sm-8 font-monospace text-break"><?= esc($payment['transaction_id'] ?? 'No attempt yet') ?></dd>
                    <dt class="col-sm-4 text-muted-ink fw-medium">Gateway order ID</dt>
                    <dd class="col-sm-8 font-monospace text-break"><?= esc($payment['gateway_order_id'] ?? '—') ?></dd>
                    <dt class="col-sm-4 text-muted-ink fw-medium">Amount</dt>
                    <dd class="col-sm-8"><?= esc(format_money($payment['amount'], $payment['currency'])) ?></dd>
                    <dt class="col-sm-4 text-muted-ink fw-medium">Signature</dt>
                    <dd class="col-sm-8"><?= (int) $payment['signature_verified'] === 1
                        ? '<span class="text-success"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Verified</span>'
                        : '<span class="text-muted-ink">Not verified</span>' ?></dd>
                    <dt class="col-sm-4 text-muted-ink fw-medium">Confirmed via</dt>
                    <dd class="col-sm-8"><?= esc(match ($payment['verified_via'] ?? null) {
                        'checkout' => 'Checkout callback + gateway API',
                        'webhook'  => 'Signed webhook',
                        'api'      => 'Gateway API status check',
                        default    => '—',
                    }) ?></dd>
                    <?php if (! empty($payment['failure_reason'])): ?>
                        <dt class="col-sm-4 text-muted-ink fw-medium">Failure reason</dt>
                        <dd class="col-sm-8 text-danger"><?= esc($payment['failure_reason']) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-4 text-muted-ink fw-medium">Paid at</dt>
                    <dd class="col-sm-8"><?= esc(format_datetime($payment['paid_at'])) ?></dd>
                    <dt class="col-sm-4 text-muted-ink fw-medium">Recorded</dt>
                    <dd class="col-sm-8 mb-0"><?= esc(format_datetime($payment['created_at'])) ?> · updated <?= esc(format_datetime($payment['updated_at'])) ?></dd>
                </dl>
            </div>
        </div>

        <div class="pankh-card mb-4">
            <div class="pankh-card__header">
                <h2 class="h6 fw-semibold mb-0">Gateway metadata</h2>
                <div class="small text-muted-ink">Safe fields only — card, bank account, UPI, email and phone details are never stored.</div>
            </div>
            <div class="pankh-card__body">
                <?php if ($metadata === []): ?>
                    <p class="small text-muted-ink mb-0">No metadata recorded yet.</p>
                <?php else: ?>
                    <dl class="row small mb-0">
                        <?php foreach ($metadata as $key => $value): ?>
                            <dt class="col-sm-4 text-muted-ink fw-medium font-monospace"><?= esc((string) $key) ?></dt>
                            <dd class="col-sm-8 font-monospace text-break"><?= esc(is_scalar($value) || $value === null ? var_export($value, true) : (string) json_encode($value)) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
            </div>
        </div>

        <div class="pankh-card">
            <div class="pankh-card__header">
                <h2 class="h6 fw-semibold mb-0">Webhook deliveries for this order</h2>
            </div>
            <?php if ($webhookEvents === []): ?>
                <div class="pankh-card__body"><p class="small text-muted-ink mb-0">No webhook deliveries matched this order.</p></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table pankh-table align-middle mb-0 small">
                        <thead><tr><th scope="col">Event</th><th scope="col">Payment</th><th scope="col">Result</th><th scope="col">Processed</th></tr></thead>
                        <tbody>
                            <?php foreach ($webhookEvents as $event): ?>
                                <tr>
                                    <td>
                                        <div class="fw-medium"><?= esc($event['event_type']) ?></div>
                                        <div class="font-monospace text-muted-ink text-break"><?= esc($event['event_id']) ?></div>
                                    </td>
                                    <td class="font-monospace text-nowrap"><?= esc($event['gateway_payment_id'] ?? '—') ?></td>
                                    <td><?= esc($event['status']) ?><?= ! empty($event['message']) ? '<div class="text-muted-ink">' . esc($event['message']) . '</div>' : '' ?></td>
                                    <td class="text-nowrap"><?= esc(format_datetime($event['processed_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="pankh-card mb-4">
            <div class="pankh-card__header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-semibold mb-0">Order</h2>
                <?= status_badge($order['payment_status']) ?>
            </div>
            <div class="pankh-card__body">
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted-ink fw-medium">Order number</dt>
                    <dd class="col-7 font-monospace text-break"><?= esc($order['order_number']) ?></dd>
                    <dt class="col-5 text-muted-ink fw-medium">Customer</dt>
                    <dd class="col-7 text-break"><?= esc($customer['name'] ?? '—') ?><div class="text-muted-ink"><?= esc($customer['email'] ?? '') ?></div></dd>
                    <?php foreach ($items as $item): ?>
                        <dt class="col-5 text-muted-ink fw-medium">Course</dt>
                        <dd class="col-7 text-break"><?= esc($item['course_title']) ?> · <?= esc(format_money($item['price'], $order['currency'])) ?></dd>
                    <?php endforeach; ?>
                    <dt class="col-5 text-muted-ink fw-medium">Order total</dt>
                    <dd class="col-7"><?= esc(format_money($order['total'], $order['currency'])) ?></dd>
                    <dt class="col-5 text-muted-ink fw-medium">Order status</dt>
                    <dd class="col-7"><?= status_badge($order['order_status']) ?></dd>
                    <dt class="col-5 text-muted-ink fw-medium">Placed</dt>
                    <dd class="col-7 mb-0"><?= esc(format_datetime($order['created_at'])) ?></dd>
                </dl>
            </div>
        </div>

        <div class="pankh-card">
            <div class="pankh-card__header">
                <h2 class="h6 fw-semibold mb-0">All attempts on this order</h2>
            </div>
            <ul class="list-group list-group-flush small">
                <?php foreach ($orderPayments as $attempt): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center gap-2<?= (int) $attempt['id'] === (int) $payment['id'] ? ' bg-light' : '' ?>">
                        <a href="<?= url_to('admin.payments.show', (int) $attempt['id']) ?>" class="font-monospace text-break text-decoration-none"><?= esc($attempt['transaction_id'] ?? 'Awaiting first attempt') ?></a>
                        <?= status_badge($attempt['status']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
