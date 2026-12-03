<?php
/**
 * Enrolled course card with lesson progress.
 *
 * @var array<string, mixed> $enrollment Row from EnrollmentModel::forStudentWithProgress()
 */
$percent  = (int) $enrollment['progress_percent'];
$thumb    = course_thumbnail_url($enrollment['course_thumbnail'] ?? null);
$canLearn = (bool) $enrollment['can_learn'];
$started  = $enrollment['completed_lessons'] > 0 || ! empty($enrollment['last_accessed_at']);
$finished = $enrollment['total_lessons'] > 0 && $percent >= 100;
?>
<div class="pankh-card pankh-enrolled-card h-100">
    <div class="pankh-enrolled-card__media" aria-hidden="true">
        <?php if ($thumb !== null): ?>
            <img src="<?= esc($thumb, 'attr') ?>" alt="" loading="lazy">
        <?php else: ?>
            <span class="pankh-course-card__placeholder"><i class="bi bi-journal-bookmark"></i></span>
        <?php endif; ?>
    </div>
    <div class="pankh-card__body d-flex flex-column flex-grow-1">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
            <h3 class="h6 fw-semibold mb-0 text-break"><?= esc($enrollment['course_title']) ?></h3>
            <?php if ($finished && $canLearn): ?>
                <span class="badge rounded-pill text-bg-success fw-medium">Completed</span>
            <?php elseif ($enrollment['status'] !== 'active' && $enrollment['status'] !== 'completed'): ?>
                <?= status_badge($enrollment['status']) ?>
            <?php endif; ?>
        </div>

        <?php if (! empty($enrollment['course_summary'])): ?>
            <p class="small text-secondary-ink mb-3"><?= esc($enrollment['course_summary']) ?></p>
        <?php endif; ?>

        <div class="mt-auto">
            <div class="d-flex justify-content-between small mb-1">
                <span class="text-secondary-ink">
                    <?= esc((string) $enrollment['completed_lessons']) ?> of <?= esc((string) $enrollment['total_lessons']) ?> lessons
                </span>
                <span class="fw-semibold"><?= esc((string) $percent) ?>%</span>
            </div>
            <div class="progress" role="progressbar" aria-label="Course progress" aria-valuenow="<?= esc((string) $percent, 'attr') ?>" aria-valuemin="0" aria-valuemax="100" style="height: 6px;">
                <div class="progress-bar" style="width: <?= esc((string) $percent, 'attr') ?>%"></div>
            </div>
            <div class="d-flex align-items-center justify-content-between gap-2 mt-3">
                <span class="small text-muted-ink">
                    <?= ! empty($enrollment['last_accessed_at'])
                        ? 'Last studied ' . esc(format_datetime($enrollment['last_accessed_at'], 'M j, Y'))
                        : 'Enrolled ' . esc(format_datetime($enrollment['enrolled_at'], 'M j, Y')) ?>
                </span>
                <?php if ($canLearn && $enrollment['total_lessons'] > 0): ?>
                    <a href="<?= url_to('student.learn', $enrollment['course_slug']) ?>" class="btn btn-sm <?= $finished ? 'btn-outline-secondary' : 'btn-primary' ?>">
                        <?= $finished ? 'Review' : ($started ? 'Continue' : 'Start') ?>
                    </a>
                <?php elseif (! $canLearn): ?>
                    <span class="small text-muted-ink"><?= $enrollment['course_status'] !== 'published' ? 'Course unavailable' : 'Access suspended' ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
