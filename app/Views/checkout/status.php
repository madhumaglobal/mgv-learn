<?= $this->extend('layouts/student') ?>

<?= $this->section('content') ?>
<?php
/**
 * Order result. "Paid" is shown only when the server marked the order paid
 * after verifying a captured payment.
 *
 * @var array<string, mixed>       $order
 * @var list<array<string, mixed>> $items
 * @var array<string, mixed>|null  $course
 * @var string                     $outcome      paid | pending | failed | refunded
 * @var array<string, mixed>|null  $payment      The captured payment, when paid
 * @var bool                       $hasAttempts
 * @var bool                       $authorized
 * @var string|null                $failureReason
 */
$amountLabel = format_money($order['total'], $order['currency']);
$canRetry    = in_array($outcome, ['pending', 'failed'], true) && $order['order_status'] === 'pending';
?>
<?= view('partials/page_header', [
    'pageTitle'    => match ($outcome) {
        'paid'     => 'Payment successful',
        'failed'   => 'Payment failed',
        'refunded' => 'Payment refunded',
        default    => $hasAttempts ? 'Payment processing' : 'Awaiting payment',
    },
    'pageSubtitle' => 'Order ' . $order['order_number'],
], ['saveData' => false]) ?>

<div class="row g-3 g-lg-4">
    <div class="col-lg-7">
        <div class="pankh-card mb-4">
            <div class="pankh-card__body text-center py-4" data-testid="order-outcome" data-outcome="<?= esc($outcome, 'attr') ?>">
                <?php if ($outcome === 'paid'): ?>
                    <div class="pankh-checkout__icon text-bg-success mb-3" aria-hidden="true"><i class="bi bi-check-lg"></i></div>
                    <h2 class="h5 fw-bold mb-1">You are enrolled!</h2>
                    <p class="text-secondary-ink mb-4">Your payment of <?= esc($amountLabel) ?> was confirmed.</p>
                    <?php if ($course !== null): ?>
                        <a href="<?= url_to('student.learn', $course['slug']) ?>" class="btn btn-primary btn-lg" data-testid="course-access">
                            <i class="bi bi-play-fill me-1" aria-hidden="true"></i>Start learning
                        </a>
                    <?php else: ?>
                        <a href="<?= url_to('student.courses') ?>" class="btn btn-primary btn-lg">Go to My Courses</a>
                    <?php endif; ?>

                <?php elseif ($outcome === 'failed'): ?>
                    <div class="pankh-checkout__icon text-bg-danger mb-3" aria-hidden="true"><i class="bi bi-x-lg"></i></div>
                    <h2 class="h5 fw-bold mb-1">Your payment did not go through</h2>
                    <p class="text-secondary-ink mb-4">
                        <?= $failureReason !== null ? esc($failureReason) . ' ' : '' ?>No access was granted. If money was deducted, the bank returns it automatically.
                    </p>
                    <?php if ($canRetry): ?>
                        <a href="<?= url_to('student.orders.pay', $order['order_number']) ?>" class="btn btn-primary btn-lg"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Try again</a>
                    <?php endif; ?>

                <?php elseif ($outcome === 'refunded'): ?>
                    <div class="pankh-checkout__icon text-bg-secondary mb-3" aria-hidden="true"><i class="bi bi-arrow-counterclockwise"></i></div>
                    <h2 class="h5 fw-bold mb-1">This order was refunded</h2>
                    <p class="text-secondary-ink mb-0">Contact us if you have questions about this order.</p>

                <?php else: ?>
                    <div class="pankh-checkout__icon text-bg-warning mb-3" aria-hidden="true"><i class="bi bi-hourglass-split"></i></div>
                    <?php if ($hasAttempts): ?>
                        <h2 class="h5 fw-bold mb-1">We are confirming your payment</h2>
                        <p class="text-secondary-ink mb-4">
                            <?= $authorized
                                ? 'Your bank approved the payment and we are waiting for it to be captured.'
                                : 'This usually takes a few seconds.' ?>
                            Course access unlocks as soon as it is confirmed.
                        </p>
                    <?php else: ?>
                        <h2 class="h5 fw-bold mb-1">This order has not been paid yet</h2>
                        <p class="text-secondary-ink mb-4">Complete the payment to unlock the course.</p>
                    <?php endif; ?>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <?php if ($hasAttempts): ?>
                            <form method="post" action="<?= url_to('student.orders.refresh', $order['order_number']) ?>" x-data="{ busy: false }" @submit="busy = true">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-primary" :disabled="busy">
                                    <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Check payment status
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canRetry): ?>
                            <a href="<?= url_to('student.orders.pay', $order['order_number']) ?>" class="btn <?= $hasAttempts ? 'btn-outline-secondary' : 'btn-primary' ?>">
                                <?= $hasAttempts ? 'Back to payment' : 'Pay now' ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="pankh-card">
            <div class="pankh-card__header">
                <h2 class="h6 fw-semibold mb-0">Order details</h2>
            </div>
            <div class="pankh-card__body">
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted-ink fw-medium">Order</dt>
                    <dd class="col-7 font-monospace text-break"><?= esc($order['order_number']) ?></dd>
                    <?php foreach ($items as $item): ?>
                        <dt class="col-5 text-muted-ink fw-medium">Course</dt>
                        <dd class="col-7 text-break"><?= esc($item['course_title']) ?></dd>
                    <?php endforeach; ?>
                    <dt class="col-5 text-muted-ink fw-medium">Amount</dt>
                    <dd class="col-7"><?= esc($amountLabel) ?></dd>
                    <dt class="col-5 text-muted-ink fw-medium">Status</dt>
                    <dd class="col-7"><?= status_badge($order['payment_status']) ?></dd>
                    <?php if ($payment !== null): ?>
                        <dt class="col-5 text-muted-ink fw-medium">Payment ID</dt>
                        <dd class="col-7 font-monospace text-break"><?= esc((string) $payment['transaction_id']) ?></dd>
                        <dt class="col-5 text-muted-ink fw-medium">Paid on</dt>
                        <dd class="col-7 mb-0"><?= esc(format_datetime($payment['paid_at'])) ?></dd>
                    <?php else: ?>
                        <dt class="col-5 text-muted-ink fw-medium">Placed on</dt>
                        <dd class="col-7 mb-0"><?= esc(format_datetime($order['created_at'])) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
