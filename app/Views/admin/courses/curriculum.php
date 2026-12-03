<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>       $course
 * @var list<array<string, mixed>> $outline
 * @var int                        $publishedLessons
 */
$courseId     = (int) $course['id'];
$openForm     = (string) old('form_key', '', false);
$lessonTotal  = array_sum(array_map(static fn (array $s): int => count($s['lessons']), $outline));
$sectionCount = count($outline);
?>
<?= view('admin/courses/_header', ['course' => $course, 'courseTab' => $courseTab], ['saveData' => false]) ?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <p class="text-secondary-ink small mb-0">
        <?= esc(number_format($sectionCount)) ?> <?= $sectionCount === 1 ? 'section' : 'sections' ?> ·
        <?= esc(number_format($lessonTotal)) ?> <?= $lessonTotal === 1 ? 'lesson' : 'lessons' ?> ·
        <?= esc(number_format($publishedLessons)) ?> published
    </p>
    <?php if ($sectionCount > 0): ?>
        <a href="#add-section" class="btn btn-outline-secondary btn-sm"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add section</a>
    <?php endif; ?>
</div>

<?php if ($course['status'] === 'draft' && $publishedLessons > 0): ?>
    <div class="alert alert-info d-flex align-items-center gap-2 small" role="status">
        <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
        <div>This course is a draft. Use <strong>Publish</strong> above when you are ready for students to see it.</div>
    </div>
<?php endif; ?>

<?php foreach ($outline as $index => $section): ?>
    <?php
    $sectionId  = (int) $section['id'];
    $formKey    = 'section-' . $sectionId;
    $hasErrors  = $openForm === $formKey;
    $isFirst    = $index === 0;
    $isLast     = $index === $sectionCount - 1;
    $lessonList = $section['lessons'];
    ?>
    <section class="pankh-card pankh-section mb-3" id="section-<?= $sectionId ?>" x-data="{ editing: <?= $hasErrors ? 'true' : 'false' ?> }">
        <div class="pankh-card__header d-flex flex-wrap align-items-start justify-content-between gap-2">
            <div class="min-w-0" x-show="!editing">
                <div class="small text-muted-ink fw-medium">Section <?= $index + 1 ?></div>
                <h2 class="h6 fw-semibold mb-0 text-break"><?= esc($section['title']) ?></h2>
                <?php if (! empty($section['description'])): ?>
                    <p class="small text-secondary-ink mb-0 mt-1"><?= esc($section['description']) ?></p>
                <?php endif; ?>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-1" x-show="!editing">
                <?= view('admin/courses/_move_buttons', [
                    'action'  => url_to('admin.sections.move', $courseId, $sectionId),
                    'isFirst' => $isFirst,
                    'isLast'  => $isLast,
                    'label'   => 'section',
                ], ['saveData' => false]) ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="editing = true">
                    <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Edit section</span>
                </button>
                <form method="post" action="<?= url_to('admin.sections.delete', $courseId, $sectionId) ?>"
                      x-data @submit="confirm($el.dataset.confirm) || $event.preventDefault()"
                      data-confirm="<?= esc(sprintf('Delete the section “%s” and its %d %s? Student progress for these lessons is removed. This cannot be undone.', $section['title'], count($lessonList), count($lessonList) === 1 ? 'lesson' : 'lessons'), 'attr') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-danger">
                        <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Delete section</span>
                    </button>
                </form>
            </div>

            <form method="post" action="<?= url_to('admin.sections.update', $courseId, $sectionId) ?>" class="w-100" x-show="editing" x-cloak novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form_key" value="<?= esc($formKey, 'attr') ?>">
                <div class="row g-2">
                    <div class="col-md-5">
                        <label for="section-title-<?= $sectionId ?>" class="form-label small fw-medium">Section title</label>
                        <input type="text" id="section-title-<?= $sectionId ?>" name="title" maxlength="200" required
                               value="<?= esc($hasErrors ? (string) old('title', '', false) : $section['title'], 'attr') ?>"
                               class="form-control form-control-sm<?= $hasErrors ? invalid_class('title') : '' ?>">
                        <?= $hasErrors ? field_error('title') : '' ?>
                    </div>
                    <div class="col-md-7">
                        <label for="section-description-<?= $sectionId ?>" class="form-label small fw-medium">Description <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <input type="text" id="section-description-<?= $sectionId ?>" name="description" maxlength="1000"
                               value="<?= esc($hasErrors ? (string) old('description', '', false) : (string) $section['description'], 'attr') ?>"
                               class="form-control form-control-sm<?= $hasErrors ? invalid_class('description') : '' ?>">
                        <?= $hasErrors ? field_error('description') : '' ?>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-2">
                    <button type="submit" class="btn btn-sm btn-primary">Save section</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="editing = false">Cancel</button>
                </div>
            </form>
        </div>

        <?php if ($lessonList === []): ?>
            <div class="pankh-card__body text-center py-4">
                <p class="small text-secondary-ink mb-2">No lessons in this section yet.</p>
                <a href="<?= url_to('admin.lessons.new', $courseId) ?>?section=<?= $sectionId ?>" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add lesson
                </a>
            </div>
        <?php else: ?>
            <ol class="list-unstyled mb-0 pankh-lesson-list">
                <?php foreach ($lessonList as $position => $lesson): ?>
                    <?php $lessonId = (int) $lesson['id']; ?>
                    <li class="pankh-lesson-row">
                        <span class="pankh-lesson-row__icon" aria-hidden="true"><i class="bi <?= lesson_type_icon($lesson['lesson_type']) ?>"></i></span>
                        <div class="min-w-0 flex-grow-1">
                            <a href="<?= url_to('admin.lessons.edit', $courseId, $lessonId) ?>" class="fw-medium text-dark text-decoration-none text-break"><?= esc($lesson['title']) ?></a>
                            <div class="d-flex flex-wrap align-items-center gap-2 small text-muted-ink">
                                <span class="text-capitalize"><?= esc($lesson['lesson_type'] === 'pdf' ? 'PDF' : $lesson['lesson_type']) ?></span>
                                <?php if (format_duration($lesson['duration']) !== ''): ?>
                                    <span>· <?= esc(format_duration($lesson['duration'])) ?></span>
                                <?php endif; ?>
                                <?php if ((int) $lesson['is_preview'] === 1): ?>
                                    <span class="badge rounded-pill text-bg-info fw-medium">Free preview</span>
                                <?php endif; ?>
                                <?php if ($lesson['status'] === 'draft'): ?>
                                    <span class="badge rounded-pill text-bg-secondary fw-medium">Draft</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-1">
                            <?= view('admin/courses/_move_buttons', [
                                'action'  => url_to('admin.lessons.move', $courseId, $lessonId),
                                'isFirst' => $position === 0,
                                'isLast'  => $position === count($lessonList) - 1,
                                'label'   => 'lesson',
                            ], ['saveData' => false]) ?>
                            <a href="<?= url_to('admin.courses.preview.lesson', $courseId, $lessonId) ?>" class="btn btn-sm btn-outline-secondary" title="Preview">
                                <i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Preview lesson</span>
                            </a>
                            <a href="<?= url_to('admin.lessons.edit', $courseId, $lessonId) ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
                                <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Edit lesson</span>
                            </a>
                            <form method="post" action="<?= url_to('admin.lessons.delete', $courseId, $lessonId) ?>"
                                  x-data @submit="confirm($el.dataset.confirm) || $event.preventDefault()"
                                  data-confirm="<?= esc(sprintf('Delete the lesson “%s”? Student progress for it is removed. This cannot be undone.', $lesson['title']), 'attr') ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                    <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Delete lesson</span>
                                </button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <div class="pankh-card__body border-top py-2">
                <a href="<?= url_to('admin.lessons.new', $courseId) ?>?section=<?= $sectionId ?>" class="btn btn-sm btn-link text-decoration-none px-0">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add lesson to this section
                </a>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<?php $newHasErrors = $openForm === 'section-new'; ?>
<section class="pankh-card<?= $sectionCount === 0 ? '' : ' mt-4' ?>" id="add-section">
    <div class="pankh-card__header">
        <h2 class="h6 fw-semibold mb-0"><?= $sectionCount === 0 ? 'Start with your first section' : 'Add a section' ?></h2>
        <?php if ($sectionCount === 0): ?>
            <p class="small text-secondary-ink mb-0 mt-1">Sections group related lessons, for example “Getting started” or “Week 1”.</p>
        <?php endif; ?>
    </div>
    <form method="post" action="<?= url_to('admin.sections.create', $courseId) ?>" class="pankh-card__body" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="form_key" value="section-new">
        <div class="row g-3">
            <div class="col-md-5">
                <label for="new-section-title" class="form-label fw-medium">Section title</label>
                <input type="text" id="new-section-title" name="title" maxlength="200" required
                       value="<?= esc($newHasErrors ? (string) old('title', '', false) : '', 'attr') ?>"
                       class="form-control<?= $newHasErrors ? invalid_class('title') : '' ?>">
                <?= $newHasErrors ? field_error('title') : '' ?>
            </div>
            <div class="col-md-7">
                <label for="new-section-description" class="form-label fw-medium">Description <span class="text-muted-ink fw-normal">(optional)</span></label>
                <input type="text" id="new-section-description" name="description" maxlength="1000"
                       value="<?= esc($newHasErrors ? (string) old('description', '', false) : '', 'attr') ?>"
                       class="form-control<?= $newHasErrors ? invalid_class('description') : '' ?>">
                <?= $newHasErrors ? field_error('description') : '' ?>
            </div>
        </div>
        <button type="submit" class="btn btn-primary mt-3"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add section</button>
    </form>
</section>
<?= $this->endSection() ?>
