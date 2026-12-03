<?= $this->extend('layouts/student') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $enrollments
 * @var string                     $filter all | in-progress | completed
 * @var array<string, int>         $counts
 */
$labels = ['all' => 'All', 'in-progress' => 'In progress', 'completed' => 'Completed'];
?>
<div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
    <?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>
    <a href="<?= url_to('web.courses') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-search me-1" aria-hidden="true"></i>Browse courses</a>
</div>

<?php if ($counts['all'] === 0): ?>
    <?= view('partials/empty_state', [
        'icon'        => 'bi-collection-play',
        'title'       => 'No courses yet',
        'text'        => 'Courses you join or purchase will appear here with your progress.',
        'actionUrl'   => url_to('web.courses'),
        'actionLabel' => 'Browse courses',
    ], ['saveData' => false]) ?>
<?php else: ?>
    <ul class="nav pankh-filter-pills gap-1 mb-4" aria-label="Filter courses">
        <?php foreach ($labels as $key => $label): ?>
            <li class="nav-item">
                <a class="nav-link<?= $filter === $key ? ' active' : '' ?>" href="<?= url_to('student.courses') . ($key === 'all' ? '' : '?filter=' . $key) ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>>
                    <?= esc($label) ?> <span class="pankh-count"><?= esc((string) $counts[$key]) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($enrollments === []): ?>
        <?= view('partials/empty_state', [
            'icon'  => $filter === 'completed' ? 'bi-trophy' : 'bi-check2-all',
            'title' => $filter === 'completed' ? 'No completed courses yet' : 'Nothing in progress',
            'text'  => $filter === 'completed' ? 'Finish every lesson in a course to see it here.' : 'You have completed all of your courses.',
        ], ['saveData' => false]) ?>
    <?php else: ?>
        <div class="row g-3 g-lg-4">
            <?php foreach ($enrollments as $enrollment): ?>
                <div class="col-md-6 col-xl-4">
                    <?= view('partials/enrollment_card', ['enrollment' => $enrollment], ['saveData' => false]) ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
