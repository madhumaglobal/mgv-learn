<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>       $course
 * @var array<string, mixed>       $lesson
 * @var list<array<string, mixed>> $outline Published lessons only
 * @var array<string, mixed>|null  $previous
 * @var array<string, mixed>|null  $next
 */
$courseId = (int) $course['id'];
$lessonId = (int) $lesson['id'];
?>
<?= view('admin/courses/_header', ['course' => $course, 'courseTab' => $courseTab], ['saveData' => false]) ?>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="pankh-card">
            <div class="pankh-card__body p-4">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h2 class="h4 fw-bold mb-0 text-break"><?= esc($lesson['title']) ?></h2>
                    <?php if ((int) $lesson['is_preview'] === 1): ?>
                        <span class="badge rounded-pill text-bg-info fw-medium">Free preview</span>
                    <?php endif; ?>
                    <?php if ($lesson['status'] === 'draft'): ?>
                        <span class="badge rounded-pill text-bg-secondary fw-medium">Draft · hidden from students</span>
                    <?php endif; ?>
                </div>

                <?= view('partials/lesson_content', ['lesson' => $lesson, 'video' => $video, 'fileUrl' => $fileUrl], ['saveData' => false]) ?>

                <div class="d-flex justify-content-between gap-2 border-top pt-3 mt-4">
                    <?php if ($previous !== null): ?>
                        <a href="<?= url_to('admin.courses.preview.lesson', $courseId, (int) $previous['id']) ?>" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Previous
                        </a>
                    <?php else: ?>
                        <span></span>
                    <?php endif; ?>
                    <a href="<?= url_to('admin.lessons.edit', $courseId, $lessonId) ?>" class="btn btn-link btn-sm text-decoration-none">
                        <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit lesson
                    </a>
                    <?php if ($next !== null): ?>
                        <a href="<?= url_to('admin.courses.preview.lesson', $courseId, (int) $next['id']) ?>" class="btn btn-outline-secondary btn-sm">
                            Next<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                        </a>
                    <?php else: ?>
                        <span></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <nav class="pankh-card" aria-label="Course curriculum">
            <div class="pankh-card__header">
                <h3 class="h6 fw-semibold mb-0">Curriculum</h3>
            </div>
            <?php if ($outline === []): ?>
                <div class="pankh-card__body small text-muted-ink">No published lessons yet.</div>
            <?php endif; ?>
            <?php foreach ($outline as $section): ?>
                <div class="pankh-preview-section">
                    <div class="fw-semibold small mb-1"><?= esc($section['title']) ?></div>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($section['lessons'] as $item): ?>
                            <?php $current = (int) $item['id'] === $lessonId; ?>
                            <li>
                                <a href="<?= url_to('admin.courses.preview.lesson', $courseId, (int) $item['id']) ?>"
                                   class="pankh-outline-link<?= $current ? ' is-current' : '' ?>"<?= $current ? ' aria-current="page"' : '' ?>>
                                    <i class="bi <?= lesson_type_icon($item['lesson_type']) ?>" aria-hidden="true"></i>
                                    <span class="text-break"><?= esc($item['title']) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </nav>
    </div>
</div>
<?= $this->endSection() ?>
