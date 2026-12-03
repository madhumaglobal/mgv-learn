<?= $this->extend('layouts/student') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, int>                                                            $stats
 * @var array{enrollment: array<string, mixed>, lesson: array<string, mixed>}|null $continue
 * @var list<array<string, mixed>>                                                    $recentCourses
 */
?>
<?= view('partials/page_header', [
    'pageTitle'    => 'Welcome back, ' . ($currentUser['name'] ?? ''),
    'pageSubtitle' => $pageSubtitle,
], ['saveData' => false]) ?>

<?php if ($continue !== null): ?>
    <?php
    $row     = $continue['enrollment'];
    $percent = (int) $row['progress_percent'];
    $thumb   = course_thumbnail_url($row['course_thumbnail'] ?? null);
    $started = $row['completed_lessons'] > 0 || ! empty($row['last_accessed_at']);
    ?>
    <section class="pankh-continue mb-4" aria-labelledby="continue-heading">
        <div class="pankh-continue__media" aria-hidden="true">
            <?php if ($thumb !== null): ?>
                <img src="<?= esc($thumb, 'attr') ?>" alt="">
            <?php else: ?>
                <span class="pankh-course-card__placeholder"><i class="bi bi-journal-bookmark"></i></span>
            <?php endif; ?>
        </div>
        <div class="pankh-continue__body">
            <div class="small fw-semibold text-uppercase text-primary mb-1" id="continue-heading" style="letter-spacing: .05em;"><?= $started ? 'Continue learning' : 'Start learning' ?></div>
            <h2 class="h5 fw-bold mb-1 text-break"><?= esc($row['course_title']) ?></h2>
            <p class="small text-secondary-ink mb-3">
                <?= $percent >= 100 ? 'Completed — review any lesson' : ($started ? 'Next up' : 'First lesson') ?>:
                <strong><?= esc($continue['lesson']['title']) ?></strong>
            </p>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <a href="<?= url_to('student.learn.lesson', $row['course_slug'], (int) $continue['lesson']['id']) ?>" class="btn btn-primary">
                    <i class="bi bi-play-fill me-1" aria-hidden="true"></i><?= $started ? 'Resume' : 'Start course' ?>
                </a>
                <div class="flex-grow-1" style="min-width: 160px; max-width: 280px;">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="text-secondary-ink"><?= esc((string) $row['completed_lessons']) ?> of <?= esc((string) $row['total_lessons']) ?> lessons</span>
                        <span class="fw-semibold"><?= esc((string) $percent) ?>%</span>
                    </div>
                    <div class="progress" role="progressbar" aria-label="Course progress" aria-valuenow="<?= esc((string) $percent, 'attr') ?>" aria-valuemin="0" aria-valuemax="100" style="height: 6px;">
                        <div class="progress-bar" style="width: <?= esc((string) $percent, 'attr') ?>%"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>

<div class="row g-3 g-lg-4 mb-4">
    <div class="col-6 col-xl-3">
        <?= view('partials/stat_card', ['icon' => 'bi-collection-play', 'label' => 'Enrolled courses', 'value' => number_format($stats['courses']), 'hint' => null]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= view('partials/stat_card', ['icon' => 'bi-trophy', 'label' => 'Courses completed', 'value' => number_format($stats['completed_courses']), 'hint' => null]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= view('partials/stat_card', ['icon' => 'bi-check2-circle', 'label' => 'Lessons completed', 'value' => number_format($stats['completed_lessons']), 'hint' => null]) ?>
    </div>
    <div class="col-6 col-xl-3">
        <?= view('partials/stat_card', ['icon' => 'bi-graph-up-arrow', 'label' => 'Overall progress', 'value' => $stats['overall_progress'] . '%', 'hint' => null]) ?>
    </div>
</div>

<div class="d-flex align-items-center justify-content-between mb-3">
    <h2 class="h6 fw-semibold mb-0">Recent courses</h2>
    <?php if ($recentCourses !== []): ?>
        <a href="<?= url_to('student.courses') ?>" class="small text-decoration-none">View all courses</a>
    <?php endif; ?>
</div>

<?php if ($recentCourses === []): ?>
    <?= view('partials/empty_state', [
        'icon'        => 'bi-mortarboard',
        'title'       => 'You are not enrolled in any courses yet',
        'text'        => 'Browse the catalog, try a free preview, and enroll to start learning.',
        'actionUrl'   => url_to('web.courses'),
        'actionLabel' => 'Browse courses',
    ], ['saveData' => false]) ?>
<?php else: ?>
    <div class="row g-3 g-lg-4">
        <?php foreach ($recentCourses as $enrollment): ?>
            <div class="col-md-6 col-xl-4">
                <?= view('partials/enrollment_card', ['enrollment' => $enrollment], ['saveData' => false]) ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
