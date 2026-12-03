<?= $this->extend('layouts/student') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed> $course
 * @var float                $amount
 * @var string               $currency
 * @var array<string, mixed> $customer
 * @var string               $gatewayLabel
 * @var bool                 $available
 * @var string               $contactUrl
 */
?>
<?= view('partials/page_header', [
    'pageTitle'    => 'Checkout',
    'pageSubtitle' => 'Review your order, then pay securely with ' . $gatewayLabel . '.',
], ['saveData' => false]) ?>

<div class="row g-3 g-lg-4">
    <div class="col-lg-7">
        <?= view('checkout/_summary', [
            'course'      => $course,
            'amountLabel' => format_money($amount, $currency),
            'email'       => (string) $customer['email'],
            'orderNumber' => null,
        ], ['saveData' => false]) ?>
    </div>

    <div class="col-lg-5">
        <div class="pankh-card">
            <div class="pankh-card__body">
                <?php if ($available): ?>
                    <form method="post" action="<?= url_to('student.checkout.start', $course['slug']) ?>"
                          x-data="{ busy: false }" @submit="if (busy) { $event.preventDefault() } busy = true">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary btn-lg w-100" :disabled="busy" data-testid="checkout-pay">
                            <span x-show="!busy"><i class="bi bi-lock me-1" aria-hidden="true"></i>Pay <?= esc(format_money($amount, $currency)) ?></span>
                            <span x-show="busy" x-cloak><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Preparing secure payment…</span>
                        </button>
                    </form>
                    <ul class="list-unstyled small text-secondary-ink mt-3 mb-0 d-grid gap-1">
                        <li><i class="bi bi-shield-check text-success me-1" aria-hidden="true"></i>Payment handled by <?= esc($gatewayLabel) ?>. We never see your card details.</li>
                        <li><i class="bi bi-unlock me-1" aria-hidden="true"></i>Full course access as soon as your payment is confirmed.</li>
                    </ul>
                <?php else: ?>
                    <div class="alert alert-warning small mb-3" role="status">
                        <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Online payments are not available right now.
                    </div>
                    <a href="<?= esc($contactUrl, 'attr') ?>" class="btn btn-outline-secondary w-100">Contact us to purchase</a>
                <?php endif; ?>
                <a href="<?= url_to('web.courses.show', $course['slug']) ?>" class="btn btn-link w-100 mt-2 text-decoration-none">Back to course</a>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
