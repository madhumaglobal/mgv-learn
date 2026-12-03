<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * Public free-preview lesson.
 *
 * @var array<string, mixed>       $course
 * @var array<string, mixed>       $lesson
 * @var int                        $lessonCount
 * @var list<array<string, mixed>> $previews Other free preview lessons, in order
 */
$slug     = (string) $course['slug'];
$duration = format_duration($lesson['duration']);
?>
<section class="py-4 py-lg-5">
    <div class="container">
        <nav aria-label="Breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= url_to('web.courses') ?>">Courses</a></li>
                <li class="breadcrumb-item"><a href="<?= url_to('web.courses.show', $slug) ?>"><?= esc($course['title']) ?></a></li>
                <li class="breadcrumb-item active text-truncate" aria-current="page"><?= esc($lesson['title']) ?></li>
            </ol>
        </nav>

        <div class="row g-4">
            <div class="col-lg-8">
                <article class="pankh-card">
                    <div class="pankh-card__body p-4 p-lg-5">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2 small">
                            <span class="badge rounded-pill text-bg-info fw-medium">Free preview</span>
                            <span class="text-muted-ink"><i class="bi <?= lesson_type_icon($lesson['lesson_type']) ?> me-1" aria-hidden="true"></i><?= esc(lesson_type_label($lesson['lesson_type'])) ?><?= $duration !== '' ? ' · ' . esc($duration) : '' ?></span>
                        </div>
                        <h1 class="h3 fw-bold mb-4"><?= esc($lesson['title']) ?></h1>
                        <?= view('partials/lesson_content', ['lesson' => $lesson, 'video' => $video, 'fileUrl' => $fileUrl, 'canDownload' => true], ['saveData' => false]) ?>
                    </div>
                </article>
            </div>

            <aside class="col-lg-4">
                <div class="pankh-card mb-4">
                    <div class="pankh-card__body p-4">
                        <h2 class="h6 fw-bold mb-1"><?= esc($course['title']) ?></h2>
                        <p class="small text-secondary-ink mb-3">You are viewing a free preview. The full course has <?= esc(count_label($lessonCount, 'lesson')) ?>.</p>
                        <?php $previewPrice = course_price_label($course, $defaultCurrency); ?>
                        <a href="<?= url_to('web.courses.show', $slug) ?>#enroll" class="btn btn-primary w-100">
                            <?= $course['access_type'] === 'free'
                                ? 'Enroll for free'
                                : ($previewPrice !== '' ? 'Get full access · ' . esc($previewPrice) : 'View full course') ?>
                        </a>
                    </div>
                </div>

                <?php if (count($previews) > 1): ?>
                    <div class="pankh-card">
                        <div class="pankh-card__header"><h2 class="h6 fw-semibold mb-0">Free previews</h2></div>
                        <div class="pankh-card__body py-2">
                            <?php foreach ($previews as $item): ?>
                                <?php $current = (int) $item['id'] === (int) $lesson['id']; ?>
                                <a href="<?= url_to('web.courses.lesson', $slug, (int) $item['id']) ?>" class="pankh-outline-link<?= $current ? ' is-current' : '' ?>"<?= $current ? ' aria-current="page"' : '' ?>>
                                    <i class="bi <?= lesson_type_icon($item['lesson_type']) ?>" aria-hidden="true"></i>
                                    <span><?= esc($item['title']) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
