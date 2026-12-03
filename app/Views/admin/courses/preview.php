<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>       $course
 * @var list<array<string, mixed>> $outline       Published lessons only
 * @var int                        $lessonCount
 * @var int                        $totalDuration Seconds
 * @var int                        $hiddenLessons Draft lessons not shown
 * @var float                      $effectivePrice
 */
$courseId = (int) $course['id'];
$thumb    = course_thumbnail_url($course['thumbnail'] ?? null);
$onSale   = $course['access_type'] === 'paid' && $course['sale_price'] !== null && $course['sale_price'] !== '';
?>
<?= view('admin/courses/_header', ['course' => $course, 'courseTab' => $courseTab], ['saveData' => false]) ?>

<div class="alert alert-light border d-flex align-items-start gap-2 small" role="status">
    <i class="bi bi-eye text-primary" aria-hidden="true"></i>
    <div>
        This is how students see the course page.
        <?php if ($course['status'] !== 'published'): ?>
            It is currently <strong><?= esc($course['status']) ?></strong>, so students cannot see it yet.
        <?php endif; ?>
        <?php if ($hiddenLessons > 0): ?>
            <?= esc(number_format($hiddenLessons)) ?> draft <?= $hiddenLessons === 1 ? 'lesson is' : 'lessons are' ?> hidden.
        <?php endif; ?>
    </div>
</div>

<div class="pankh-card overflow-hidden mb-4">
    <div class="row g-0">
        <div class="col-lg-5">
            <?php if ($thumb !== null): ?>
                <img src="<?= esc($thumb, 'attr') ?>" alt="" class="pankh-preview-cover">
            <?php else: ?>
                <div class="pankh-preview-cover pankh-preview-cover--empty" aria-hidden="true"><i class="bi bi-journal-bookmark"></i></div>
            <?php endif; ?>
        </div>
        <div class="col-lg-7">
            <div class="pankh-card__body p-4 p-lg-5">
                <h2 class="h3 fw-bold mb-2 text-break"><?= esc($course['title']) ?></h2>
                <?php if (! empty($course['short_description'])): ?>
                    <p class="text-secondary-ink mb-3"><?= esc($course['short_description']) ?></p>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-3 small text-secondary-ink mb-4">
                    <span><i class="bi bi-collection-play me-1" aria-hidden="true"></i><?= esc(number_format($lessonCount)) ?> <?= $lessonCount === 1 ? 'lesson' : 'lessons' ?></span>
                    <?php if (format_duration($totalDuration) !== ''): ?>
                        <span><i class="bi bi-clock me-1" aria-hidden="true"></i><?= esc(format_duration($totalDuration)) ?></span>
                    <?php endif; ?>
                </div>

                <div class="d-flex flex-wrap align-items-baseline gap-2">
                    <?php if ($course['access_type'] === 'free'): ?>
                        <span class="h4 fw-bold mb-0">Free</span>
                    <?php elseif ($course['access_type'] === 'external'): ?>
                        <?php if ($effectivePrice > 0): ?>
                            <span class="h4 fw-bold mb-0"><?= esc(format_money($effectivePrice, $defaultCurrency)) ?></span>
                            <?php if (course_on_sale($course)): ?>
                                <span class="text-muted-ink text-decoration-line-through"><?= esc(format_money($course['price'], $defaultCurrency)) ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <span class="badge rounded-pill text-bg-light border text-secondary fw-medium"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>External / Affiliate link</span>
                    <?php else: ?>
                        <span class="h4 fw-bold mb-0"><?= esc(format_money($effectivePrice, $defaultCurrency)) ?></span>
                        <?php if ($onSale): ?>
                            <span class="text-muted-ink text-decoration-line-through"><?= esc(format_money($course['price'], $defaultCurrency)) ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php if ($course['access_type'] === 'external' && ! empty($course['external_url'])): ?>
                    <div class="small text-muted-ink mt-2 text-break">
                        <strong>Link:</strong> <?= esc($course['external_url']) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="pankh-card h-100">
            <div class="pankh-card__header">
                <h3 class="h6 fw-semibold mb-0">About this course</h3>
            </div>
            <div class="pankh-card__body">
                <?php if (! empty($course['description'])): ?>
                    <div class="pankh-prose"><?= format_paragraphs($course['description']) ?></div>
                <?php else: ?>
                    <p class="small text-muted-ink mb-0">No full description yet. Add one on the Details tab.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="pankh-card">
            <div class="pankh-card__header">
                <h3 class="h6 fw-semibold mb-0">Curriculum</h3>
            </div>
            <?php if ($outline === []): ?>
                <div class="pankh-card__body small text-muted-ink">No published lessons yet.</div>
            <?php else: ?>
                <?php foreach ($outline as $section): ?>
                    <div class="pankh-preview-section">
                        <div class="fw-semibold small mb-1"><?= esc($section['title']) ?></div>
                        <ul class="list-unstyled mb-0">
                            <?php foreach ($section['lessons'] as $lesson): ?>
                                <li class="d-flex align-items-center gap-2 py-1 small">
                                    <i class="bi <?= lesson_type_icon($lesson['lesson_type']) ?> text-muted-ink" aria-hidden="true"></i>
                                    <a href="<?= url_to('admin.courses.preview.lesson', $courseId, (int) $lesson['id']) ?>" class="text-decoration-none text-break flex-grow-1"><?= esc($lesson['title']) ?></a>
                                    <?php if ((int) $lesson['is_preview'] === 1): ?>
                                        <span class="badge rounded-pill text-bg-info fw-medium">Preview</span>
                                    <?php else: ?>
                                        <i class="bi bi-lock text-muted-ink" title="Enrolled students only" aria-label="Enrolled students only"></i>
                                    <?php endif; ?>
                                    <?php if (format_duration($lesson['duration']) !== ''): ?>
                                        <span class="text-muted-ink text-nowrap"><?= esc(format_duration($lesson['duration'])) ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
