<?= $this->extend('layouts/student') ?>

<?= $this->section('content') ?>
<?php
/**
 * Opens the gateway checkout. Success here only means "the gateway returned a
 * payment"; the server verifies it before the order page shows confirmation.
 *
 * @var array<string, mixed>      $order
 * @var array<string, mixed>|null $course
 * @var array<string, mixed>      $customer
 * @var string                    $gatewayLabel
 * @var bool                      $available
 * @var string                    $scriptUrl
 * @var string|null               $failureReason
 * @var bool                      $autoOpen
 * @var array<string, mixed>      $options      Public checkout options (key ID, gateway order ID, ...)
 */
$amountLabel = format_money($order['total'], $order['currency']);
?>
<?= view('partials/page_header', [
    'pageTitle'    => 'Complete your payment',
    'pageSubtitle' => 'Secure checkout by ' . $gatewayLabel . '.',
], ['saveData' => false]) ?>

<div class="row g-3 g-lg-4">
    <div class="col-lg-7">
        <?= view('checkout/_summary', [
            'course'      => $course,
            'amountLabel' => $amountLabel,
            'email'       => (string) $customer['email'],
            'orderNumber' => $order['order_number'],
        ], ['saveData' => false]) ?>
    </div>

    <div class="col-lg-5">
        <div class="pankh-card" x-data="pankhCheckout({ optionsId: 'pankh-checkout-options', autoOpen: <?= $available && $autoOpen ? 'true' : 'false' ?> })">
            <div class="pankh-card__body">
                <?php if (! $available): ?>
                    <div class="alert alert-warning small mb-0" role="status">
                        <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Online payments are not available right now. Please try again later.
                    </div>
                <?php else: ?>
                    <?php if ($failureReason !== null && session()->getFlashdata('error') === null): ?>
                        <div class="alert alert-danger small" role="alert">
                            <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Your last payment attempt failed: <?= esc($failureReason) ?> You can try again.
                        </div>
                    <?php endif; ?>

                    <div x-show="state === 'processing'" x-cloak class="text-center py-3" role="status" aria-live="polite">
                        <div class="spinner-border text-primary mb-3" aria-hidden="true"></div>
                        <div class="fw-semibold">Confirming your payment…</div>
                        <div class="small text-secondary-ink">Please keep this page open.</div>
                    </div>

                    <div x-show="state === 'checking'" x-cloak class="text-center py-3" role="status" aria-live="polite">
                        <div class="spinner-border text-primary mb-3" aria-hidden="true"></div>
                        <div class="fw-semibold">Checking the payment status…</div>
                    </div>

                    <div x-show="state === 'cancelled'" x-cloak class="alert alert-secondary small" role="status">
                        The payment window was closed before paying. Nothing was charged.
                    </div>

                    <div x-show="state === 'unavailable'" x-cloak class="alert alert-warning small" role="alert">
                        The secure payment window could not be loaded. Check your connection or disable content blockers, then reload this page.
                    </div>

                    <div x-show="state !== 'processing' && state !== 'checking'">
                        <button type="button" class="btn btn-primary btn-lg w-100" @click="open()" :disabled="state === 'opening'" data-testid="pay-now">
                            <span x-show="state !== 'opening'"><i class="bi bi-lock me-1" aria-hidden="true"></i><?= $failureReason !== null ? 'Try again' : 'Pay' ?> <?= esc($amountLabel) ?></span>
                            <span x-show="state === 'opening'" x-cloak><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Opening secure checkout…</span>
                        </button>
                        <p class="small text-muted-ink text-center mt-3 mb-0">
                            Already paid? <a href="<?= url_to('student.orders.show', $order['order_number']) ?>">Check your order status</a>.
                        </p>
                    </div>

                    <form method="post" action="<?= url_to('student.orders.verify', $order['order_number']) ?>" x-ref="verifyForm" class="d-none">
                        <?= csrf_field() ?>
                        <input type="hidden" name="gateway_payment_id" value="">
                        <input type="hidden" name="gateway_order_id" value="">
                        <input type="hidden" name="signature" value="">
                    </form>
                    <form method="post" action="<?= url_to('student.orders.failed', $order['order_number']) ?>" x-ref="failedForm" class="d-none">
                        <?= csrf_field() ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($available): ?>
    <script type="application/json" id="pankh-checkout-options"><?= json_encode($options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if ($available): ?>
    <script src="<?= esc($scriptUrl, 'attr') ?>"></script>
<?php endif; ?>
<?= $this->endSection() ?>
