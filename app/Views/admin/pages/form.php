<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>|null $page       Null when creating
 * @var string                    $formAction
 */
$isEdit = $page !== null;
$value  = static fn (string $key, string $default = ''): string => (string) old($key, (string) ($page[$key] ?? $default), false);
$status = $value('status', 'draft') === 'published' ? 'published' : 'draft';
$footer = old('show_in_footer', null, false) !== null
    ? (string) old('show_in_footer', '0', false) === '1'
    : (int) ($page['show_in_footer'] ?? 0) === 1;
$showTestimonials = old('show_testimonials', null, false) !== null
    ? (string) old('show_testimonials', '1', false) === '1'
    : (int) ($page['show_testimonials'] ?? 1) === 1;
?>
<nav aria-label="Breadcrumb" class="mb-2">
    <a href="<?= url_to('admin.pages') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All pages</a>
</nav>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>

<form method="post" action="<?= esc($formAction, 'attr') ?>" novalidate>
    <?= csrf_field() ?>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="mgv-card mb-4">
                <div class="mgv-card__header"><h2 class="h6 fw-semibold mb-0">Page content</h2></div>
                <div class="mgv-card__body">
                    <div class="mb-3">
                        <label for="field-title" class="form-label fw-medium">Title</label>
                        <input type="text" id="field-title" name="title" maxlength="200" required
                               value="<?= esc($value('title'), 'attr') ?>" class="form-control<?= invalid_class('title') ?>">
                        <?= field_error('title') ?>
                    </div>

                    <div>
                        <label for="field-content" class="form-label fw-medium">Content</label>
                        <textarea id="field-content" name="content" rows="16" maxlength="20000"
                                  class="form-control<?= invalid_class('content') ?>"><?= esc($value('content')) ?></textarea>
                        <?= field_error('content') ?>
                        <details class="small text-secondary-ink mt-2">
                            <summary class="fw-medium">Formatting help</summary>
                            <ul class="mb-0 mt-2 ps-3">
                                <li>Leave a blank line between paragraphs.</li>
                                <li><code>## Heading</code> and <code>### Smaller heading</code></li>
                                <li><code>- Bullet item</code> and <code>1. Numbered item</code></li>
                                <li><code>**bold text**</code> and <code>_italic text_</code></li>
                                <li><code>[link text](https://example.com)</code> or <code>[Courses](/courses)</code></li>
                            </ul>
                        </details>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="mgv-card mb-4">
                <div class="mgv-card__header"><h2 class="h6 fw-semibold mb-0">Visibility</h2></div>
                <div class="mgv-card__body">
                    <div class="mb-3">
                        <label for="field-status" class="form-label fw-medium">Status</label>
                        <select id="field-status" name="status" class="form-select<?= invalid_class('status') ?>">
                            <option value="draft"<?= $status === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                            <option value="published"<?= $status === 'published' ? ' selected' : '' ?>>Published</option>
                        </select>
                        <?= field_error('status') ?>
                    </div>

                    <input type="hidden" name="show_in_footer" value="0">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-show_in_footer" name="show_in_footer" value="1"<?= $footer ? ' checked' : '' ?>>
                        <label class="form-check-label" for="field-show_in_footer">Show link in footer</label>
                    </div>
                    <div class="form-text mb-3">To add it to the header, use Navigation.</div>

                    <input type="hidden" name="show_testimonials" value="0">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-show_testimonials" name="show_testimonials" value="1"<?= $showTestimonials ? ' checked' : '' ?>>
                        <label class="form-check-label" for="field-show_testimonials">Show testimonials on this page</label>
                    </div>
                    <div class="form-text">Turn off to hide the before-footer testimonials section on this page.</div>
                </div>
            </div>

            <div class="mgv-card mb-4">
                <div class="mgv-card__header"><h2 class="h6 fw-semibold mb-0">Web address &amp; search</h2></div>
                <div class="mgv-card__body">
                    <div class="mb-3">
                        <label for="field-slug" class="form-label fw-medium">URL slug <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <div class="input-group">
                            <span class="input-group-text">/p/</span>
                            <input type="text" id="field-slug" name="slug" maxlength="150" spellcheck="false" autocomplete="off"
                                   value="<?= esc($value('slug'), 'attr') ?>" class="form-control font-monospace<?= invalid_class('slug') ?>">
                        </div>
                        <div class="form-text">Lowercase letters, numbers, and hyphens. Leave blank to generate it from the title.</div>
                        <?= field_error('slug') ?>
                    </div>

                    <div>
                        <label for="field-meta_description" class="form-label fw-medium">Search description <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <textarea id="field-meta_description" name="meta_description" rows="3" maxlength="255"
                                  class="form-control<?= invalid_class('meta_description') ?>"><?= esc($value('meta_description')) ?></textarea>
                        <div class="form-text">Shown in search results. Up to 255 characters.</div>
                        <?= field_error('meta_description') ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 justify-content-between">
        <div>
            <?php if ($isEdit && $page['status'] === 'published'): ?>
                <a href="<?= url_to('web.page', $page['slug']) ?>" class="btn btn-outline-secondary" target="_blank" rel="noopener"><i class="bi bi-eye me-1" aria-hidden="true"></i>View page</a>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save page</button>
    </div>
</form>

<?php if ($isEdit): ?>
    <div class="mgv-card border-danger-subtle mt-4">
        <div class="mgv-card__body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h2 class="h6 fw-semibold mb-1">Delete this page</h2>
                <p class="small text-secondary-ink mb-0">This also removes any menu links that point to it.</p>
            </div>
            <form method="post" action="<?= url_to('admin.pages.delete', (int) $page['id']) ?>" onsubmit="return confirm('Delete this page? This cannot be undone.');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete page</button>
            </form>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
