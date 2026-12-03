<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>|null $post
 * @var string                    $formAction
 */
$isEdit   = $post !== null;
$value    = static fn (string $key, string $default = ''): string => (string) old($key, (string) ($post[$key] ?? $default), false);
$status   = $value('status', 'draft') === 'published' ? 'published' : 'draft';
$imageUrl = $isEdit ? blog_image_url(isset($post['featured_image']) ? (string) $post['featured_image'] : null) : null;
$maxKb    = \App\Libraries\UploadStorage::effectiveMaxKb(config(\Config\Uploads::class)->blogImageMaxKb);
?>
<nav aria-label="Breadcrumb" class="mb-2">
    <a href="<?= url_to('admin.blog') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All posts</a>
</nav>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>

<form method="post" action="<?= esc($formAction, 'attr') ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="mgv-card mb-4">
                <div class="mgv-card__header"><h2 class="h6 fw-semibold mb-0">Post</h2></div>
                <div class="mgv-card__body">
                    <div class="mb-3">
                        <label for="field-title" class="form-label fw-medium">Title</label>
                        <input type="text" id="field-title" name="title" maxlength="200" required
                               value="<?= esc($value('title'), 'attr') ?>" class="form-control<?= invalid_class('title') ?>">
                        <?= field_error('title') ?>
                    </div>

                    <div class="mb-3">
                        <label for="field-excerpt" class="form-label fw-medium">Excerpt <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <textarea id="field-excerpt" name="excerpt" rows="3" maxlength="300"
                                  class="form-control<?= invalid_class('excerpt') ?>"><?= esc($value('excerpt')) ?></textarea>
                        <div class="form-text">A short summary for the blog list. Also used as the search description when you leave that field empty.</div>
                        <?= field_error('excerpt') ?>
                    </div>

                    <div>
                        <label id="content-label" for="field-content" class="form-label fw-medium">Content</label>
                        <div class="mgv-editor<?= invalid_class('content') ?>" data-mgv-editor>
                            <div class="mgv-editor__toolbar" role="toolbar" aria-label="Formatting">
                                <button type="button" class="mgv-editor__button" data-command="bold" aria-label="Bold" title="Bold" aria-pressed="false"><i class="bi bi-type-bold" aria-hidden="true"></i></button>
                                <button type="button" class="mgv-editor__button" data-command="italic" aria-label="Italic" title="Italic" aria-pressed="false"><i class="bi bi-type-italic" aria-hidden="true"></i></button>
                                <span class="mgv-editor__divider" aria-hidden="true"></span>
                                <button type="button" class="mgv-editor__button" data-command="h2" aria-label="Heading" title="Heading" aria-pressed="false"><i class="bi bi-type-h2" aria-hidden="true"></i></button>
                                <button type="button" class="mgv-editor__button" data-command="h3" aria-label="Subheading" title="Subheading" aria-pressed="false"><i class="bi bi-type-h3" aria-hidden="true"></i></button>
                                <span class="mgv-editor__divider" aria-hidden="true"></span>
                                <button type="button" class="mgv-editor__button" data-command="ul" aria-label="Bulleted list" title="Bulleted list" aria-pressed="false"><i class="bi bi-list-ul" aria-hidden="true"></i></button>
                                <button type="button" class="mgv-editor__button" data-command="ol" aria-label="Numbered list" title="Numbered list" aria-pressed="false"><i class="bi bi-list-ol" aria-hidden="true"></i></button>
                                <span class="mgv-editor__divider" aria-hidden="true"></span>
                                <button type="button" class="mgv-editor__button" data-command="link" aria-label="Link" title="Link" aria-pressed="false"><i class="bi bi-link-45deg" aria-hidden="true"></i></button>
                            </div>
                            <div class="mgv-editor__link">
                                <label class="mgv-editor__link-field">
                                    <span class="visually-hidden">Link address</span>
                                    <input type="text" class="form-control form-control-sm" placeholder="https://example.com or /courses" autocomplete="off" spellcheck="false" data-link-url>
                                </label>
                                <button type="button" class="btn btn-sm btn-primary" data-link-apply>Apply</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-link-remove>Remove</button>
                                <button type="button" class="btn btn-sm btn-link" data-link-cancel>Cancel</button>
                                <p class="mgv-editor__link-error" data-link-error hidden></p>
                            </div>
                            <div class="mgv-editor__surface mgv-prose" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="content-label" data-placeholder="Write the post"></div>
                            <div class="mgv-editor__meta"><span data-editor-count>0 / 20,000</span></div>
                            <textarea id="field-content" name="content" rows="16" maxlength="20000"
                                      class="form-control mgv-editor__source<?= invalid_class('content') ?>"><?= esc($value('content')) ?></textarea>
                            <details class="mgv-editor__help small text-secondary-ink mt-2">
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
                        <?= field_error('content') ?>
                        <div class="form-text">Headings, lists, bold, italic, and links appear on the post as you format them here.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="mgv-card mb-4">
                <div class="mgv-card__header"><h2 class="h6 fw-semibold mb-0">Visibility</h2></div>
                <div class="mgv-card__body">
                    <label for="field-status" class="form-label fw-medium">Status</label>
                    <select id="field-status" name="status" class="form-select<?= invalid_class('status') ?>">
                        <option value="draft"<?= $status === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                        <option value="published"<?= $status === 'published' ? ' selected' : '' ?>>Published</option>
                    </select>
                    <?= field_error('status') ?>
                    <div class="form-text mb-0">Published posts appear on the blog. Add Blog to the header from Navigation.</div>
                </div>
            </div>

            <div class="mgv-card mb-4">
                <div class="mgv-card__header"><h2 class="h6 fw-semibold mb-0">Featured image</h2></div>
                <div class="mgv-card__body">
                    <?php if ($imageUrl !== null): ?>
                        <img src="<?= esc($imageUrl, 'attr') ?>" alt="" class="mgv-blog-cover mb-3">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="field-remove_featured_image" name="remove_featured_image" value="1">
                            <label class="form-check-label small" for="field-remove_featured_image">Remove current image</label>
                        </div>
                    <?php endif; ?>
                    <label for="field-featured_image" class="form-label fw-medium">Image <span class="text-muted-ink fw-normal">(optional)</span></label>
                    <input type="file" id="field-featured_image" name="featured_image" accept="image/png,image/jpeg,image/webp"
                           class="form-control<?= invalid_class('featured_image') ?>">
                    <div class="form-text">JPG, PNG, or WebP up to <?= esc(\App\Libraries\UploadStorage::formatKb($maxKb)) ?>. Shown on the post and when the link is shared.</div>
                    <?= field_error('featured_image') ?>
                </div>
            </div>

            <div class="mgv-card mb-4">
                <div class="mgv-card__header"><h2 class="h6 fw-semibold mb-0">Web address &amp; search</h2></div>
                <div class="mgv-card__body">
                    <div class="mb-3">
                        <label for="field-slug" class="form-label fw-medium">URL slug <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <div class="input-group">
                            <span class="input-group-text">/blog/</span>
                            <input type="text" id="field-slug" name="slug" maxlength="150" spellcheck="false" autocomplete="off"
                                   value="<?= esc($value('slug'), 'attr') ?>" class="form-control font-monospace<?= invalid_class('slug') ?>">
                        </div>
                        <div class="form-text">Lowercase letters, numbers, and hyphens. Leave blank to generate it from the title.</div>
                        <?= field_error('slug') ?>
                    </div>

                    <div class="mb-3">
                        <label for="field-meta_title" class="form-label fw-medium">Search title <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <input type="text" id="field-meta_title" name="meta_title" maxlength="70"
                               value="<?= esc($value('meta_title'), 'attr') ?>" class="form-control<?= invalid_class('meta_title') ?>">
                        <div class="form-text">Shown in the browser tab and search results. Defaults to the post title. About 60 characters.</div>
                        <?= field_error('meta_title') ?>
                    </div>

                    <div>
                        <label for="field-meta_description" class="form-label fw-medium">Search description <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <textarea id="field-meta_description" name="meta_description" rows="3" maxlength="160"
                                  class="form-control<?= invalid_class('meta_description') ?>"><?= esc($value('meta_description')) ?></textarea>
                        <div class="form-text">Shown in search results and link previews. Defaults to the excerpt. About 160 characters.</div>
                        <?= field_error('meta_description') ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 justify-content-between">
        <div>
            <?php if ($isEdit && $post['status'] === 'published'): ?>
                <a href="<?= url_to('web.blog.show', $post['slug']) ?>" class="btn btn-outline-secondary" target="_blank" rel="noopener"><i class="bi bi-eye me-1" aria-hidden="true"></i>View post</a>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save post</button>
    </div>
</form>

<?php if ($isEdit): ?>
    <div class="mgv-card border-danger-subtle mt-4">
        <div class="mgv-card__body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h2 class="h6 fw-semibold mb-1">Delete this post</h2>
                <p class="small text-secondary-ink mb-0">The post and its featured image are removed. This cannot be undone.</p>
            </div>
            <form method="post" action="<?= url_to('admin.blog.delete', (int) $post['id']) ?>" onsubmit="return confirm('Delete this post? This cannot be undone.');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete post</button>
            </form>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/mgv-editor.js') ?>?v=<?= (int) @filemtime(FCPATH . 'assets/js/mgv-editor.js') ?>"></script>
<?= $this->endSection() ?>
