<?php
/**
 * Course page header: title, status, section tabs, and status actions.
 *
 * @var array<string, mixed> $course
 * @var string               $courseTab details|curriculum|preview
 */
$courseId = (int) $course['id'];
$tabs     = [
    'details'    => ['label' => 'Details', 'icon' => 'bi-pencil-square', 'url' => url_to('admin.courses.edit', $courseId)],
    'curriculum' => ['label' => 'Curriculum', 'icon' => 'bi-list-nested', 'url' => url_to('admin.curriculum', $courseId)],
    'preview'    => ['label' => 'Preview', 'icon' => 'bi-eye', 'url' => url_to('admin.courses.preview', $courseId)],
];
$statusUrl = url_to('admin.courses.status', $courseId);
?>
<nav aria-label="Breadcrumb" class="mb-2">
    <a href="<?= url_to('admin.courses') ?>" class="small text-decoration-none">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All courses
    </a>
</nav>

<div class="pankh-page-header mb-3">
    <div class="min-w-0">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h1 class="pankh-page-header__title mb-0 text-break"><?= esc($course['title']) ?></h1>
            <?= status_badge($course['status']) ?>
        </div>
        <p class="pankh-page-header__subtitle font-monospace small"><?= esc($course['slug']) ?></p>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if ($course['status'] === 'published'): ?>
            <form method="post" action="<?= $statusUrl ?>" x-data @submit="confirm($el.dataset.confirm) || $event.preventDefault()"
                  data-confirm="Unpublish this course? It will be hidden from students until you publish it again.">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="draft">
                <input type="hidden" name="return_to" value="<?= esc($courseTab, 'attr') ?>">
                <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-eye-slash me-1" aria-hidden="true"></i>Unpublish</button>
            </form>
        <?php elseif ($course['status'] === 'draft'): ?>
            <form method="post" action="<?= $statusUrl ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="published">
                <input type="hidden" name="return_to" value="<?= esc($courseTab, 'attr') ?>">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-broadcast me-1" aria-hidden="true"></i>Publish</button>
            </form>
        <?php endif; ?>

        <?php if ($course['status'] === 'archived'): ?>
            <form method="post" action="<?= $statusUrl ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="draft">
                <input type="hidden" name="return_to" value="<?= esc($courseTab, 'attr') ?>">
                <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Restore to draft</button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= $statusUrl ?>" x-data @submit="confirm($el.dataset.confirm) || $event.preventDefault()"
                  data-confirm="Archive this course? It will be hidden from students. Existing enrollments and orders are kept.">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="archived">
                <input type="hidden" name="return_to" value="<?= esc($courseTab, 'attr') ?>">
                <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-archive me-1" aria-hidden="true"></i>Archive</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<ul class="nav nav-underline pankh-course-tabs mb-4">
    <?php foreach ($tabs as $key => $tab): ?>
        <li class="nav-item">
            <a class="nav-link<?= $courseTab === $key ? ' active' : '' ?>" href="<?= esc($tab['url'], 'attr') ?>"<?= $courseTab === $key ? ' aria-current="page"' : '' ?>>
                <i class="bi <?= esc($tab['icon'], 'attr') ?> me-1" aria-hidden="true"></i><?= esc($tab['label']) ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
