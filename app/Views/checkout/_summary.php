<?php
/**
 * Order summary card shared by the checkout pages.
 *
 * @var array<string, mixed>|null $course
 * @var string                    $amountLabel  Formatted amount (from the database price)
 * @var string|null               $email
 * @var string|null               $orderNumber
 */
$thumb = $course !== null ? course_thumbnail_url($course['thumbnail'] ?? null) : null;
?>
<div class="pankh-card">
    <div class="pankh-card__header">
        <h2 class="h6 fw-semibold mb-0">Order summary</h2>
    </div>
    <div class="pankh-card__body">
        <div class="d-flex gap-3 align-items-center mb-3">
            <div class="pankh-checkout__thumb flex-shrink-0" aria-hidden="true">
                <?php if ($thumb !== null): ?>
                    <img src="<?= esc($thumb, 'attr') ?>" alt="">
                <?php else: ?>
                    <span class="pankh-course-card__placeholder"><i class="bi bi-journal-bookmark"></i></span>
                <?php endif; ?>
            </div>
            <div class="min-w-0">
                <div class="small text-muted-ink">Course</div>
                <div class="fw-semibold text-break" data-testid="checkout-course"><?= esc($course['title'] ?? 'Course no longer available') ?></div>
            </div>
        </div>
        <dl class="row small mb-0">
            <?php if (! empty($orderNumber)): ?>
                <dt class="col-5 text-muted-ink fw-medium">Order</dt>
                <dd class="col-7 font-monospace text-break"><?= esc($orderNumber) ?></dd>
            <?php endif; ?>
            <?php if (! empty($email)): ?>
                <dt class="col-5 text-muted-ink fw-medium">Receipt email</dt>
                <dd class="col-7 text-break"><?= esc($email) ?></dd>
            <?php endif; ?>
            <dt class="col-5 text-muted-ink fw-medium border-top pt-2 mb-0">Total</dt>
            <dd class="col-7 fw-bold fs-6 border-top pt-2 mb-0" data-testid="checkout-amount">
                <?= esc($amountLabel) ?>
                <?php if (! empty($taxDisplayNote)): ?>
                    <div class="small fw-normal text-muted-ink"><?= esc($taxDisplayNote) ?></div>
                <?php endif; ?>
            </dd>
        </dl>
    </div>
</div>
