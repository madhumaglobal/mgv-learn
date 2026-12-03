<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>       $course
 * @var array<string, mixed>|null  $lesson Null when creating
 * @var list<array<string, mixed>> $sections
 * @var int                        $sectionId
 * @var string                     $formAction
 * @var int                        $pdfKb
 * @var bool                       $hasFile
 */
$isEdit   = $lesson !== null;
$courseId = (int) $course['id'];
$value    = static fn (string $key, string $default = ''): string => (string) old($key, (string) ($lesson[$key] ?? $default), false);
$type     = $value('lesson_type', 'text');
$type     = in_array($type, ['text', 'video', 'pdf'], true) ? $type : 'text';
$section  = (int) old('section_id', (string) $sectionId, false);
$status   = $value('status', 'published');
$minutes  = (string) old('duration_minutes', $isEdit && (int) $lesson['duration'] > 0 ? (string) (int) ceil((int) $lesson['duration'] / 60) : '', false);
$preview  = old('is_preview', $isEdit ? (string) (int) $lesson['is_preview'] : '0', false) === '1';
$types    = [
    'text'  => ['label' => 'Text', 'icon' => 'bi-file-text', 'hint' => 'Written lesson'],
    'video' => ['label' => 'Video', 'icon' => 'bi-play-circle', 'hint' => 'YouTube or Vimeo'],
    'pdf'   => ['label' => 'PDF', 'icon' => 'bi-file-earmark-pdf', 'hint' => 'Downloadable document'],
];
?>
<?= view('admin/courses/_header', ['course' => $course, 'courseTab' => $courseTab], ['saveData' => false]) ?>

<div class="d-flex align-items-center justify-content-between gap-2 mb-3">
    <h2 class="h5 fw-semibold mb-0"><?= $isEdit ? 'Edit lesson' : 'New lesson' ?></h2>
    <?php if ($isEdit): ?>
        <a href="<?= url_to('admin.courses.preview.lesson', $courseId, (int) $lesson['id']) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-eye me-1" aria-hidden="true"></i>Preview
        </a>
    <?php endif; ?>
</div>

<form method="post" action="<?= esc($formAction, 'attr') ?>" enctype="multipart/form-data" novalidate x-data="{ type: '<?= esc($type, 'js') ?>' }">
    <?= csrf_field() ?>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="pankh-card">
                <div class="pankh-card__body">
                    <div class="mb-4">
                        <label for="field-title" class="form-label fw-medium">Lesson title</label>
                        <input type="text" id="field-title" name="title" maxlength="200" required
                               value="<?= esc($value('title'), 'attr') ?>" class="form-control<?= invalid_class('title') ?>">
                        <?= field_error('title') ?>
                    </div>

                    <fieldset class="mb-4">
                        <legend class="form-label fw-medium fs-6">Lesson type</legend>
                        <div class="row g-2">
                            <?php foreach ($types as $key => $meta): ?>
                                <div class="col-sm-4">
                                    <input type="radio" class="btn-check" name="lesson_type" id="type-<?= $key ?>" value="<?= $key ?>" x-model="type"<?= $type === $key ? ' checked' : '' ?>>
                                    <label class="pankh-choice w-100" for="type-<?= $key ?>">
                                        <i class="bi <?= $meta['icon'] ?>" aria-hidden="true"></i>
                                        <span><strong class="d-block"><?= esc($meta['label']) ?></strong><span class="small text-muted-ink"><?= esc($meta['hint']) ?></span></span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?= field_error('lesson_type') ?>
                    </fieldset>

                    <div class="mb-4" x-show="type === 'video'"<?= $type !== 'video' ? ' x-cloak' : '' ?>>
                        <label for="field-video_url" class="form-label fw-medium">Video link</label>
                        <input type="url" id="field-video_url" name="video_url" maxlength="500" spellcheck="false" inputmode="url"
                               placeholder="https://www.youtube.com/watch?v=…"
                               value="<?= esc($value('video_url'), 'attr') ?>" class="form-control<?= invalid_class('video_url') ?>">
                        <div class="form-text">Paste the video page link from YouTube or Vimeo. Embed codes are not accepted.</div>
                        <?= field_error('video_url') ?>
                    </div>

                    <div class="mb-4" x-show="type === 'pdf'"<?= $type !== 'pdf' ? ' x-cloak' : '' ?>>
                        <label for="field-attachment" class="form-label fw-medium"><?= $hasFile ? 'Replace PDF' : 'PDF file' ?></label>
                        <?php if ($hasFile): ?>
                            <div class="d-flex align-items-center gap-2 small mb-2">
                                <i class="bi bi-file-earmark-pdf text-danger" aria-hidden="true"></i>
                                <a href="<?= url_to('admin.lessons.file', $courseId, (int) $lesson['id']) ?>" target="_blank" rel="noopener">View current PDF</a>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="field-attachment" name="attachment" accept=".pdf,application/pdf"
                               class="form-control<?= invalid_class('attachment') ?>">
                        <div class="form-text">PDF up to <?= esc(\App\Libraries\UploadStorage::formatKb($pdfKb)) ?>.<?= $hasFile ? ' Leave empty to keep the current file.' : '' ?></div>
                        <?= field_error('attachment') ?>
                    </div>

                    <div>
                        <label for="field-content" class="form-label fw-medium">
                            <span x-text="type === 'text' ? 'Lesson content' : 'Notes (optional)'"><?= $type === 'text' ? 'Lesson content' : 'Notes (optional)' ?></span>
                        </label>
                        <textarea id="field-content" name="content" rows="12" maxlength="100000"
                                  class="form-control<?= invalid_class('content') ?>"><?= esc($value('content')) ?></textarea>
                        <div class="form-text">Plain text. Leave a blank line between paragraphs.</div>
                        <?= field_error('content') ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="pankh-card mb-4">
                <div class="pankh-card__body">
                    <div class="mb-3">
                        <label for="field-section_id" class="form-label fw-medium">Section</label>
                        <select id="field-section_id" name="section_id" class="form-select<?= invalid_class('section_id') ?>">
                            <?php foreach ($sections as $option): ?>
                                <option value="<?= (int) $option['id'] ?>"<?= (int) $option['id'] === $section ? ' selected' : '' ?>><?= esc($option['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error('section_id') ?>
                    </div>

                    <div class="mb-3">
                        <label for="field-status" class="form-label fw-medium">Visibility</label>
                        <select id="field-status" name="status" class="form-select<?= invalid_class('status') ?>">
                            <option value="published"<?= $status === 'published' ? ' selected' : '' ?>>Published</option>
                            <option value="draft"<?= $status === 'draft' ? ' selected' : '' ?>>Draft</option>
                        </select>
                        <div class="form-text">Draft lessons stay hidden from students, even in a published course.</div>
                        <?= field_error('status') ?>
                    </div>

                    <div class="mb-3">
                        <label for="field-duration_minutes" class="form-label fw-medium">Duration <span class="text-muted-ink fw-normal">(minutes, optional)</span></label>
                        <input type="number" id="field-duration_minutes" name="duration_minutes" min="0" max="1440" step="1" inputmode="numeric"
                               value="<?= esc($minutes, 'attr') ?>" class="form-control<?= invalid_class('duration_minutes') ?>">
                        <?= field_error('duration_minutes') ?>
                    </div>

                    <input type="hidden" name="is_preview" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-is_preview" name="is_preview" value="1"<?= $preview ? ' checked' : '' ?>>
                        <label class="form-check-label fw-medium" for="field-is_preview">Free preview</label>
                    </div>
                    <div class="form-text">Anyone can view preview lessons before enrolling.</div>
                    <?= field_error('is_preview') ?>
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i><?= $isEdit ? 'Save lesson' : 'Add lesson' ?>
                </button>
                <a href="<?= url_to('admin.curriculum', $courseId) ?>#section-<?= $section ?>" class="btn btn-outline-secondary">Back to curriculum</a>
            </div>
        </div>
    </div>
</form>
<?= $this->endSection() ?>
