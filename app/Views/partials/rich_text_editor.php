<?php
/**
 * Formatting editor for content rendered with format_page_content().
 * Pages using it must also load assets/js/mgv-editor.js.
 *
 * @var string $editorField
 * @var string $editorLabel
 * @var string $editorValue
 * @var string $editorPlaceholder
 */
$editorMaxKb = \App\Libraries\UploadStorage::effectiveMaxKb(config(\Config\Uploads::class)->contentImageMaxKb);
$editorMedia = rtrim(site_url(ltrim(\App\Libraries\ContentImages::PREFIX, '/')), '/') . '/';
?>
<label id="<?= esc($editorField, 'attr') ?>-label" for="field-<?= esc($editorField, 'attr') ?>" class="form-label fw-medium"><?= esc($editorLabel) ?></label>
<div class="mgv-editor<?= invalid_class($editorField) ?>" data-mgv-editor
     data-upload-url="<?= esc(url_to('admin.content_images.create'), 'attr') ?>"
     data-media-url="<?= esc($editorMedia, 'attr') ?>"
     data-csrf-name="<?= esc(csrf_token(), 'attr') ?>"
     data-max-kb="<?= (int) $editorMaxKb ?>"
     data-max-label="<?= esc(\App\Libraries\UploadStorage::formatKb($editorMaxKb), 'attr') ?>">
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
        <button type="button" class="mgv-editor__button" data-command="image" aria-label="Image" title="Add image"><i class="bi bi-image" aria-hidden="true"></i></button>
        <input type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden data-image-file>
    </div>
    <div class="mgv-editor__link" data-link-bar>
        <label class="mgv-editor__link-field">
            <span class="visually-hidden">Link address</span>
            <input type="text" class="form-control form-control-sm" placeholder="https://example.com or /courses" autocomplete="off" spellcheck="false" data-link-url>
        </label>
        <button type="button" class="btn btn-sm btn-primary" data-link-apply>Apply</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-link-remove>Remove</button>
        <button type="button" class="btn btn-sm btn-link" data-link-cancel>Cancel</button>
        <p class="mgv-editor__link-error" data-link-error hidden></p>
    </div>
    <div class="mgv-editor__link" data-image-bar>
        <label class="mgv-editor__link-field">
            <span class="visually-hidden">Image description</span>
            <input type="text" class="form-control form-control-sm" maxlength="200" placeholder="Describe this image (optional)" autocomplete="off" data-image-alt>
        </label>
        <button type="button" class="btn btn-sm btn-primary" data-image-apply>Apply</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-image-remove>Remove image</button>
        <button type="button" class="btn btn-sm btn-link" data-image-cancel>Cancel</button>
    </div>
    <p class="mgv-editor__status" role="status" aria-live="polite" data-image-status hidden></p>
    <div class="mgv-editor__surface mgv-prose" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="<?= esc($editorField, 'attr') ?>-label" data-placeholder="<?= esc($editorPlaceholder, 'attr') ?>"></div>
    <div class="mgv-editor__meta"><span data-editor-count>0 / 20,000</span></div>
    <textarea id="field-<?= esc($editorField, 'attr') ?>" name="<?= esc($editorField, 'attr') ?>" rows="16" maxlength="20000"
              class="form-control mgv-editor__source<?= invalid_class($editorField) ?>"><?= esc($editorValue) ?></textarea>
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
<?= field_error($editorField) ?>
