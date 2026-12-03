<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>       $course
 * @var list<array<string, mixed>> $outline       Sections with published lessons
 * @var int                        $lessonCount
 * @var int                        $previewCount
 * @var int                        $totalDuration Seconds
 * @var bool                       $hasAccess
 * @var array<string, mixed>|null  $progress
 */
$slug         = (string) $course['slug'];
$thumb        = course_thumbnail_url($course['thumbnail'] ?? null);
$completedIds = $progress['completedIds'] ?? [];
$typeCounts   = array_count_values(array_column(\App\Services\LearningService::lessonSequence($outline), 'lesson_type'));
$duration     = format_duration($totalDuration);
?>
<section class="pankh-course-hero">
    <div class="container">
        <nav aria-label="Breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= url_to('web.courses') ?>">Courses</a></li>
                <li class="breadcrumb-item active text-truncate" aria-current="page"><?= esc($course['title']) ?></li>
            </ol>
        </nav>
        <div class="row">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?php if ($course['access_type'] === 'free'): ?>
                        <span class="badge rounded-pill text-bg-success fw-medium">Free course</span>
                    <?php elseif ($course['access_type'] === 'external'): ?>
                        <span class="badge rounded-pill text-bg-primary fw-medium"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>External course</span>
                    <?php else: ?>
                        <span class="badge rounded-pill text-bg-primary fw-medium">Paid course</span>
                    <?php endif; ?>
                    <?php if ((int) ($course['is_featured'] ?? 0) === 1): ?>
                        <span class="badge rounded-pill text-bg-light border fw-medium"><i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i>Featured</span>
                    <?php endif; ?>
                </div>
                <h1 class="pankh-course-hero__title"><?= esc($course['title']) ?></h1>
                <?php if (! empty($course['short_description'])): ?>
                    <p class="lead text-secondary-ink mb-4"><?= esc($course['short_description']) ?></p>
                <?php endif; ?>
                <ul class="pankh-meta list-unstyled">
                    <?php if ($lessonCount > 0): ?>
                        <li><i class="bi bi-layers" aria-hidden="true"></i><?= esc(count_label(count($outline), 'section')) ?></li>
                        <li><i class="bi bi-collection-play" aria-hidden="true"></i><?= esc(count_label($lessonCount, 'lesson')) ?></li>
                        <?php if ($duration !== ''): ?><li><i class="bi bi-clock" aria-hidden="true"></i><?= esc($duration) ?> total</li><?php endif; ?>
                        <?php if ($previewCount > 0): ?><li><i class="bi bi-unlock" aria-hidden="true"></i><?= esc(count_label($previewCount, 'free preview')) ?></li><?php endif; ?>
                    <?php endif; ?>
                    <li><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>Updated <?= esc(format_datetime($course['updated_at'], 'M Y')) ?></li>
                </ul>
            </div>
        </div>
    </div>
</section>

<section class="pb-5">
    <div class="container">
        <div class="row g-4 g-xl-5">
            <aside class="col-lg-4 order-lg-2">
                <div class="pankh-course-aside">
                    <div class="pankh-card overflow-hidden">
                        <?php if ($thumb !== null): ?>
                            <img src="<?= esc($thumb, 'attr') ?>" alt="" class="pankh-course-aside__cover">
                        <?php else: ?>
                            <div class="pankh-course-aside__cover pankh-course-card__placeholder" aria-hidden="true"><i class="bi bi-journal-bookmark"></i></div>
                        <?php endif; ?>
                        <div class="pankh-card__body p-4">
                            <?= $this->include('web/courses/_enroll_panel') ?>

                            <?php if ($lessonCount > 0): ?>
                                <h2 class="h6 fw-semibold mt-4 mb-2">This course includes</h2>
                                <ul class="list-unstyled small text-secondary-ink d-flex flex-column gap-2 mb-0">
                                    <li><i class="bi bi-collection-play me-2 text-primary" aria-hidden="true"></i><?= esc(count_label($lessonCount, 'lesson')) ?><?= $duration !== '' ? ' · ' . esc($duration) : '' ?></li>
                                    <?php if (($typeCounts['video'] ?? 0) > 0): ?><li><i class="bi bi-play-circle me-2 text-primary" aria-hidden="true"></i><?= esc(count_label($typeCounts['video'], 'video lesson')) ?></li><?php endif; ?>
                                    <?php if (($typeCounts['pdf'] ?? 0) > 0): ?><li><i class="bi bi-file-earmark-pdf me-2 text-primary" aria-hidden="true"></i><?= esc(count_label($typeCounts['pdf'], 'downloadable PDF')) ?></li><?php endif; ?>
                                    <?php if (($typeCounts['text'] ?? 0) > 0): ?><li><i class="bi bi-file-text me-2 text-primary" aria-hidden="true"></i><?= esc(count_label($typeCounts['text'], 'reading')) ?></li><?php endif; ?>
                                    <?php if ($course['access_type'] !== 'external'): ?>
                                        <li><i class="bi bi-graph-up-arrow me-2 text-primary" aria-hidden="true"></i>Progress tracking</li>
                                    <?php endif; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </aside>

            <div class="col-lg-8 order-lg-1">
                <?php if (! empty($course['description'])): ?>
                    <div class="pankh-card mb-4">
                        <div class="pankh-card__body p-4">
                            <h2 class="h5 fw-bold mb-3">About this course</h2>
                            <div class="pankh-prose"><?= format_paragraphs($course['description']) ?></div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($outline !== []): ?>
                <div class="pankh-card" x-data="{ open: <?= esc(json_encode(array_fill(0, count($outline), true)), 'attr') ?> }">
                    <div class="pankh-card__header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <h2 class="h5 fw-bold mb-0">Curriculum</h2>
                            <div class="small text-muted-ink"><?= esc(count_label(count($outline), 'section')) ?> · <?= esc(count_label($lessonCount, 'lesson')) ?></div>
                        </div>
                        <?php if (count($outline) > 1): ?>
                            <button type="button" class="btn btn-link btn-sm text-decoration-none px-0" x-cloak
                                    @click="const all = open.every(Boolean); open = open.map(() => !all)"
                                    x-text="open.every(Boolean) ? 'Collapse all' : 'Expand all'"></button>
                        <?php endif; ?>
                    </div>

                    <?php foreach ($outline as $index => $section): ?>
                        <?php $sectionDuration = format_duration(array_sum(array_column($section['lessons'], 'duration'))); ?>
                        <div class="pankh-curriculum-section">
                            <button type="button" class="pankh-curriculum-section__toggle" @click="open[<?= (int) $index ?>] = !open[<?= (int) $index ?>]"
                                    :aria-expanded="open[<?= (int) $index ?>] ? 'true' : 'false'" aria-controls="section-<?= (int) $section['id'] ?>">
                                <i class="bi bi-chevron-down pankh-curriculum-section__chevron" :class="!open[<?= (int) $index ?>] && 'is-collapsed'" aria-hidden="true"></i>
                                <span class="flex-grow-1 text-start">
                                    <span class="d-block fw-semibold"><?= esc($section['title']) ?></span>
                                    <?php if (! empty($section['description'])): ?>
                                        <span class="d-block small text-muted-ink fw-normal"><?= esc($section['description']) ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="small text-muted-ink text-nowrap fw-normal"><?= esc(count_label(count($section['lessons']), 'lesson')) ?><?= $sectionDuration !== '' ? ' · ' . esc($sectionDuration) : '' ?></span>
                            </button>
                            <ul class="list-unstyled mb-0" id="section-<?= (int) $section['id'] ?>" x-show="open[<?= (int) $index ?>]">
                                <?php foreach ($section['lessons'] as $lesson): ?>
                                    <?php
                                    $lessonId  = (int) $lesson['id'];
                                    $isPreview = (int) $lesson['is_preview'] === 1;
                                    $done      = in_array($lessonId, $completedIds, true);
                                    $href      = $hasAccess
                                        ? url_to('student.learn.lesson', $slug, $lessonId)
                                        : ($isPreview ? url_to('web.courses.lesson', $slug, $lessonId) : null);
                                    ?>
                                    <li class="pankh-curriculum-lesson">
                                        <i class="bi <?= $done ? 'bi-check-circle-fill text-success' : lesson_type_icon($lesson['lesson_type']) . ' text-muted-ink' ?>" aria-hidden="true"></i>
                                        <span class="flex-grow-1 min-w-0">
                                            <?php if ($href !== null): ?>
                                                <a href="<?= esc($href, 'attr') ?>" class="text-decoration-none"><?= esc($lesson['title']) ?></a>
                                            <?php else: ?>
                                                <span class="text-secondary-ink"><?= esc($lesson['title']) ?></span>
                                            <?php endif; ?>
                                            <?php if ($done): ?><span class="visually-hidden">(completed)</span><?php endif; ?>
                                        </span>
                                        <?php if ($isPreview && ! $hasAccess): ?>
                                            <a href="<?= esc($href, 'attr') ?>" class="badge rounded-pill text-bg-info text-decoration-none fw-medium">Free preview</a>
                                        <?php endif; ?>
                                        <?php if (format_duration($lesson['duration']) !== ''): ?>
                                            <span class="small text-muted-ink text-nowrap"><?= esc(format_duration($lesson['duration'])) ?></span>
                                        <?php endif; ?>
                                        <?php if (! $hasAccess && ! $isPreview): ?>
                                            <i class="bi bi-lock text-muted-ink" title="Enroll to unlock" aria-label="Locked: enroll to unlock"></i>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
