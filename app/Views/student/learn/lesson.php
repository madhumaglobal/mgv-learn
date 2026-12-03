<?= $this->extend('layouts/learn') ?>

<?php
/**
 * @var array<string, mixed>       $course
 * @var array<string, mixed>       $lesson
 * @var array<string, mixed>|null  $section
 * @var list<array<string, mixed>> $outline
 * @var array{completedIds: list<int>, completed: int, total: int, percent: int} $progress
 * @var bool                       $isCompleted
 * @var int                        $position    1-based position of this lesson
 * @var int                        $lessonTotal
 * @var array<string, mixed>|null  $previous
 * @var array<string, mixed>|null  $next
 */
$slug     = (string) $course['slug'];
$lessonId = (int) $lesson['id'];
$duration = format_duration($lesson['duration']);
?>

<?= $this->section('outline') ?>
<div class="pankh-learn__outline-head">
    <div>
        <div class="fw-semibold">Course content</div>
        <div class="small text-muted-ink"><?= esc((string) $progress['completed']) ?> of <?= esc((string) $progress['total']) ?> completed</div>
    </div>
    <button type="button" class="btn btn-sm btn-link text-secondary d-lg-none p-1" @click="outlineOpen = false" aria-label="Close lesson list">
        <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>
</div>
<nav class="pankh-learn__outline-body">
    <?php foreach ($outline as $index => $item): ?>
        <?php
        $sectionIds  = array_map('intval', array_column($item['lessons'], 'id'));
        $sectionDone = count(array_intersect($sectionIds, $progress['completedIds']));
        ?>
        <div class="pankh-learn__section">
            <div class="pankh-learn__section-title">
                <span><?= esc($item['title']) ?></span>
                <span class="small text-muted-ink fw-normal text-nowrap"><?= esc((string) $sectionDone) ?>/<?= esc((string) count($sectionIds)) ?></span>
            </div>
            <ul class="list-unstyled mb-0">
                <?php foreach ($item['lessons'] as $entry): ?>
                    <?php
                    $entryId = (int) $entry['id'];
                    $current = $entryId === $lessonId;
                    $done    = in_array($entryId, $progress['completedIds'], true);
                    ?>
                    <li>
                        <a href="<?= url_to('student.learn.lesson', $slug, $entryId) ?>" class="pankh-learn__lesson<?= $current ? ' is-current' : '' ?>"<?= $current ? ' aria-current="page"' : '' ?>>
                            <i class="bi <?= $done ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted-ink' ?>" aria-hidden="true"></i>
                            <span class="flex-grow-1 min-w-0">
                                <span class="d-block text-break"><?= esc($entry['title']) ?></span>
                                <span class="small text-muted-ink">
                                    <i class="bi <?= lesson_type_icon($entry['lesson_type']) ?> me-1" aria-hidden="true"></i><?= esc(lesson_type_label($entry['lesson_type'])) ?><?= format_duration($entry['duration']) !== '' ? ' · ' . esc(format_duration($entry['duration'])) : '' ?>
                                </span>
                            </span>
                            <?php if ($done): ?><span class="visually-hidden">Completed</span><?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endforeach; ?>
</nav>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<article class="pankh-learn__article">
    <div class="small text-muted-ink mb-2">
        <?php if ($section !== null): ?><?= esc($section['title']) ?> · <?php endif; ?>Lesson <?= esc((string) $position) ?> of <?= esc((string) $lessonTotal) ?>
    </div>
    <h1 class="h3 fw-bold mb-2"><?= esc($lesson['title']) ?></h1>
    <div class="d-flex flex-wrap align-items-center gap-3 small text-secondary-ink mb-4">
        <span><i class="bi <?= lesson_type_icon($lesson['lesson_type']) ?> me-1" aria-hidden="true"></i><?= esc(lesson_type_label($lesson['lesson_type'])) ?> lesson</span>
        <?php if ($duration !== ''): ?><span><i class="bi bi-clock me-1" aria-hidden="true"></i><?= esc($duration) ?></span><?php endif; ?>
        <?php if ($isCompleted): ?><span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Completed</span><?php endif; ?>
    </div>

    <?= view('partials/lesson_content', ['lesson' => $lesson, 'video' => $video, 'fileUrl' => $fileUrl, 'canDownload' => true], ['saveData' => false]) ?>

    <div class="pankh-learn__complete">
        <?php if ($isCompleted): ?>
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-check-circle-fill text-success fs-4" aria-hidden="true"></i>
                <div>
                    <div class="fw-semibold">You completed this lesson</div>
                    <form method="post" action="<?= url_to('student.learn.incomplete', $slug, $lessonId) ?>" class="d-inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Mark as not completed</button>
                    </form>
                </div>
            </div>
            <?php if ($next !== null): ?>
                <a href="<?= url_to('student.learn.lesson', $slug, (int) $next['id']) ?>" class="btn btn-primary">
                    Next lesson<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                </a>
            <?php endif; ?>
        <?php else: ?>
            <div>
                <div class="fw-semibold">Finished this lesson?</div>
                <div class="small text-secondary-ink">Mark it complete to update your course progress.</div>
            </div>
            <form method="post" action="<?= url_to('student.learn.complete', $slug, $lessonId) ?>" class="d-flex flex-wrap gap-2">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Mark as complete</button>
                <?php if ($next !== null): ?>
                    <button type="submit" name="advance" value="1" class="btn btn-primary">Complete &amp; continue<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>

    <nav class="pankh-learn__pager" aria-label="Lesson navigation">
        <?php if ($previous !== null): ?>
            <a href="<?= url_to('student.learn.lesson', $slug, (int) $previous['id']) ?>" class="pankh-learn__pager-link">
                <span class="small text-muted-ink"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Previous</span>
                <span class="text-truncate"><?= esc($previous['title']) ?></span>
            </a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <?php if ($next !== null): ?>
            <a href="<?= url_to('student.learn.lesson', $slug, (int) $next['id']) ?>" class="pankh-learn__pager-link text-end">
                <span class="small text-muted-ink">Next<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></span>
                <span class="text-truncate"><?= esc($next['title']) ?></span>
            </a>
        <?php endif; ?>
    </nav>
</article>
<?= $this->endSection() ?>
