<?php
/**
 * Course page call to action. Every button here performs a real action.
 *
 * @var array<string, mixed>      $course
 * @var string                    $cta          admin | enrolled | suspended | free | paid
 * @var array<string, mixed>|null $progress     From LearningService::progress() when enrolled
 * @var array<string, mixed>|null $resumeLesson
 * @var string                    $contactUrl
 * @var bool                      $contactOpen  Whether the contact page can reach anyone
 * @var bool                      $checkoutOpen Whether online checkout is configured for this paid course
 * @var string                    $gatewayLabel
 * @var array<string, mixed>|null $currentUser
 * @var string                    $defaultCurrency
 */
$slug = (string) $course['slug'];
?>
<div class="pankh-enroll" id="enroll">
    <?php if ($cta === 'enrolled'): ?>
        <?php
        $percent  = (int) $progress['percent'];
        $label    = $percent >= 100 ? 'Review course' : ($progress['completed'] > 0 ? 'Continue learning' : 'Start learning');
        $resumeTo = $resumeLesson !== null ? url_to('student.learn.lesson', $slug, (int) $resumeLesson['id']) : url_to('student.learn', $slug);
        ?>
        <div class="d-flex align-items-center gap-2 mb-2">
            <span class="badge rounded-pill text-bg-success fw-medium"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Enrolled</span>
            <?php if ($percent >= 100): ?><span class="small fw-semibold text-success">Course completed</span><?php endif; ?>
        </div>
        <div class="d-flex justify-content-between small mb-1">
            <span class="text-secondary-ink"><?= esc((string) $progress['completed']) ?> of <?= esc((string) $progress['total']) ?> lessons</span>
            <span class="fw-semibold"><?= esc((string) $percent) ?>%</span>
        </div>
        <div class="progress mb-3" role="progressbar" aria-label="Course progress" aria-valuenow="<?= esc((string) $percent, 'attr') ?>" aria-valuemin="0" aria-valuemax="100" style="height: 8px;">
            <div class="progress-bar" style="width: <?= esc((string) $percent, 'attr') ?>%"></div>
        </div>
        <a href="<?= esc($resumeTo, 'attr') ?>" class="btn btn-primary btn-lg w-100">
            <i class="bi bi-play-fill me-1" aria-hidden="true"></i><?= esc($label) ?>
        </a>
        <?php if ($resumeLesson !== null && $percent < 100 && $progress['completed'] > 0): ?>
            <p class="small text-muted-ink text-center mt-2 mb-0">Next up: <?= esc($resumeLesson['title']) ?></p>
        <?php endif; ?>

    <?php elseif ($cta === 'suspended'): ?>
        <div class="alert alert-warning small mb-3" role="status">
            <i class="bi bi-pause-circle me-1" aria-hidden="true"></i>Your access to this course is currently suspended.
        </div>
        <?php if ($contactOpen): ?>
            <a href="<?= esc($contactUrl, 'attr') ?>" class="btn btn-outline-secondary w-100">Contact us about access</a>
        <?php endif; ?>

    <?php elseif ($cta === 'admin'): ?>
        <p class="small text-secondary-ink mb-3">You are signed in as an administrator. Students see the enroll button here.</p>
        <div class="d-grid gap-2">
            <a href="<?= url_to('admin.courses.edit', (int) $course['id']) ?>" class="btn btn-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Manage course</a>
            <a href="<?= url_to('admin.enrollments') ?>" class="btn btn-outline-secondary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Enroll a student</a>
        </div>

    <?php elseif ($cta === 'external'): ?>
        <?php
        $priceLabel  = course_price_label($course, $defaultCurrency);
        $buttonLabel = trim((string) ($course['external_button_text'] ?? ''));
        $buttonLabel = $buttonLabel !== '' ? $buttonLabel : ($priceLabel !== '' ? 'Buy now' : 'Go to course');
        $newTab      = (int) ($course['external_new_tab'] ?? 1) === 1;
        ?>
        <?php if ($priceLabel !== ''): ?>
            <div class="pankh-enroll__price">
                <?php if (course_on_sale($course)): ?>
                    <span class="pankh-price__was"><?= esc(format_money($course['price'], $defaultCurrency)) ?></span>
                <?php endif; ?>
                <span><?= esc($priceLabel) ?></span>
            </div>
            <?php if (! empty($taxDisplayNote)): ?>
                <p class="small text-muted-ink mb-3"><?= esc($taxDisplayNote) ?></p>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (! empty($externalUrl)): ?>
            <a href="<?= esc($externalUrl, 'attr') ?>" class="btn btn-primary btn-lg w-100" data-testid="external-course-link"
               <?= $newTab ? 'target="_blank" ' : '' ?>rel="noopener noreferrer sponsored">
                <?= esc($buttonLabel) ?><i class="bi <?= $newTab ? 'bi-box-arrow-up-right' : 'bi-arrow-right' ?> ms-2" aria-hidden="true"></i>
            </a>
            <p class="small text-muted-ink text-center mt-2 mb-0">
                <?= $priceLabel !== '' ? 'You will be redirected to an external page to complete your purchase.' : 'Opens on an external site.' ?>
            </p>
        <?php elseif ($contactOpen): ?>
            <a href="<?= esc($contactUrl, 'attr') ?>" class="btn btn-primary btn-lg w-100"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Contact us to purchase</a>
        <?php endif; ?>

    <?php else: ?>
        <div class="pankh-enroll__price">
            <?php if ($cta === 'paid' && course_on_sale($course)): ?>
                <span class="pankh-price__was"><?= esc(format_money($course['price'], $defaultCurrency)) ?></span>
            <?php endif; ?>
            <span><?= esc(course_price_label($course, $defaultCurrency)) ?></span>
        </div>
        <?php if ($cta === 'paid' && ! empty($taxDisplayNote)): ?>
            <p class="small text-muted-ink mb-3"><?= esc($taxDisplayNote) ?></p>
        <?php endif; ?>

        <?php if ($cta === 'free'): ?>
            <?php if (! empty($currentUser)): ?>
                <form method="post" action="<?= url_to('student.enroll', $slug) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-primary btn-lg w-100"><i class="bi bi-mortarboard me-1" aria-hidden="true"></i>Enroll for free</button>
                </form>
                <p class="small text-muted-ink text-center mt-2 mb-0">Instant access to every lesson.</p>
            <?php elseif (! empty($studentLoginEnabled)): ?>
                <a href="<?= url_to('student.enroll.start', $slug) ?>" class="btn btn-primary btn-lg w-100"><i class="bi bi-mortarboard me-1" aria-hidden="true"></i>Enroll for free</a>
                <p class="small text-muted-ink text-center mt-2 mb-0">Sign in or create a free student account to enroll.</p>
            <?php elseif ($contactOpen): ?>
                <a href="<?= esc($contactUrl, 'attr') ?>" class="btn btn-primary btn-lg w-100"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Contact us to enroll</a>
            <?php endif; ?>
        <?php elseif (! empty($checkoutOpen)): ?>
            <a href="<?= empty($currentUser) ? url_to('web.checkout', $slug) : url_to('student.checkout', $slug) ?>" class="btn btn-primary btn-lg w-100" data-testid="buy-course">
                <i class="bi bi-bag-check me-1" aria-hidden="true"></i>Buy now
            </a>
            <p class="small text-muted-ink text-center mt-2 mb-0">
                <?php if (empty($currentUser)): ?>
                    Secure payment by <?= esc($gatewayLabel) ?>. Your account is created at checkout, or sign in if you have one.
                <?php else: ?>
                    Secure payment by <?= esc($gatewayLabel) ?>. Instant access once confirmed.
                <?php endif; ?>
            </p>
        <?php else: ?>
            <p class="small text-secondary-ink mb-3">
                Online checkout is not available right now. Once your payment is arranged, an administrator enrolls you and the full course unlocks in your account.
            </p>
            <?php if ($contactOpen): ?>
                <a href="<?= esc($contactUrl, 'attr') ?>" class="btn btn-primary btn-lg w-100"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Contact us to purchase</a>
            <?php endif; ?>
            <?php if (empty($currentUser) && ! empty($registrationEnabled)): ?>
                <p class="small text-muted-ink text-center mt-2 mb-0">
                    You will need a student account: <a href="<?= url_to('web.register') ?>">create one free</a>.
                </p>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
