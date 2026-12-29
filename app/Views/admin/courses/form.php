<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed>|null $course     Null when creating
 * @var string                    $formAction
 * @var int                       $thumbnailKb
 */
$isEdit       = $course !== null;
$value        = static fn (string $key, string $default = ''): string => (string) old($key, (string) ($course[$key] ?? $default), false);
$rawAccess    = $value('access_type', $defaultAccessType ?? 'free');
$access       = in_array($rawAccess, ['free', 'paid', 'external'], true) ? $rawAccess : 'free';
$checkoutMode = $checkoutMode ?? \App\Services\SettingsService::CHECKOUT_MODE_GATEWAY;
$showPaid     = $checkoutMode !== \App\Services\SettingsService::CHECKOUT_MODE_EXTERNAL || $access === 'paid';
$showExternal = $checkoutMode !== \App\Services\SettingsService::CHECKOUT_MODE_GATEWAY || $access === 'external';
$choiceCol    = ($showPaid && $showExternal) ? 'col-sm-4' : 'col-sm-6';
$price        = $value('price');
$price        = $isEdit && (($course['access_type'] === 'free') || ($course['access_type'] === 'external' && (float) ($course['price'] ?? 0) <= 0)) && old('price', null, false) === null ? '' : $price;
$externalTab  = $value('external_new_tab', '1') === '1';
$thumb        = $isEdit ? course_thumbnail_url($course['thumbnail'] ?? null) : null;
?>

<?php if ($isEdit): ?>
    <?= view('admin/courses/_header', ['course' => $course, 'courseTab' => $courseTab], ['saveData' => false]) ?>
<?php else: ?>
    <nav aria-label="Breadcrumb" class="mb-2">
        <a href="<?= url_to('admin.courses') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All courses</a>
    </nav>
    <?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>
<?php endif; ?>

<form method="post" action="<?= esc($formAction, 'attr') ?>" enctype="multipart/form-data" novalidate x-data="{ access: '<?= esc($access, 'js') ?>' }">
    <?= csrf_field() ?>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="mgv-card mb-4">
                <div class="mgv-card__header">
                    <h2 class="h6 fw-semibold mb-0">Course details</h2>
                </div>
                <div class="mgv-card__body">
                    <div class="mb-3">
                        <label for="field-title" class="form-label fw-medium">Title</label>
                        <input type="text" id="field-title" name="title" maxlength="200" required
                               value="<?= esc($value('title'), 'attr') ?>" class="form-control<?= invalid_class('title') ?>">
                        <?= field_error('title') ?>
                    </div>

                    <div class="mb-3">
                        <label for="field-slug" class="form-label fw-medium">URL slug <span class="text-muted-ink fw-normal">(optional)</span></label>
                        <input type="text" id="field-slug" name="slug" maxlength="200" spellcheck="false" autocomplete="off"
                               value="<?= esc($value('slug'), 'attr') ?>" class="form-control font-monospace<?= invalid_class('slug') ?>">
                        <div class="form-text">Lowercase letters, numbers, and hyphens. Leave blank to generate it from the title.</div>
                        <?= field_error('slug') ?>
                    </div>

                    <div class="mb-3">
                        <label for="field-short_description" class="form-label fw-medium">Short description</label>
                        <textarea id="field-short_description" name="short_description" rows="2" maxlength="500"
                                  class="form-control<?= invalid_class('short_description') ?>"><?= esc($value('short_description')) ?></textarea>
                        <div class="form-text">One or two sentences shown on course cards. Up to 500 characters.</div>
                        <?= field_error('short_description') ?>
                    </div>

                    <div>
                        <?= view('partials/rich_text_editor', [
                            'editorField'       => 'description',
                            'editorLabel'       => 'Full description',
                            'editorValue'       => $value('description'),
                            'editorPlaceholder' => 'Describe the course',
                        ], ['saveData' => false]) ?>
                        <div class="form-text">Headings, lists, bold, italic, links, and images appear on the course page as you add them here. Click an image to describe or remove it.</div>
                    </div>
                </div>
            </div>

            <div class="mgv-card">
                <div class="mgv-card__header">
                    <h2 class="h6 fw-semibold mb-0">Access &amp; pricing</h2>
                </div>
                <div class="mgv-card__body">
                    <fieldset class="mb-3">
                        <legend class="form-label fw-medium fs-6">Access</legend>
                        <div class="row g-2">
                            <div class="<?= $choiceCol ?>">
                                <input type="radio" class="btn-check" name="access_type" id="access-free" value="free" x-model="access"<?= $access === 'free' ? ' checked' : '' ?>>
                                <label class="mgv-choice w-100" for="access-free">
                                    <i class="bi bi-unlock" aria-hidden="true"></i>
                                    <span><strong class="d-block">Free</strong><span class="small text-muted-ink">Students enroll at no cost.</span></span>
                                </label>
                            </div>
                            <?php if ($showPaid): ?>
                                <div class="<?= $choiceCol ?>">
                                    <input type="radio" class="btn-check" name="access_type" id="access-paid" value="paid" x-model="access"<?= $access === 'paid' ? ' checked' : '' ?>>
                                    <label class="mgv-choice w-100" for="access-paid">
                                        <i class="bi bi-credit-card" aria-hidden="true"></i>
                                        <span><strong class="d-block">Paid</strong><span class="small text-muted-ink">Built-in checkout.</span></span>
                                    </label>
                                </div>
                            <?php endif; ?>
                            <?php if ($showExternal): ?>
                                <div class="<?= $choiceCol ?>">
                                    <input type="radio" class="btn-check" name="access_type" id="access-external" value="external" x-model="access"<?= $access === 'external' ? ' checked' : '' ?>>
                                    <label class="mgv-choice w-100" for="access-external">
                                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                        <span><strong class="d-block">External / Affiliate</strong><span class="small text-muted-ink">Payment or affiliate link.</span></span>
                                    </label>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (! $showExternal): ?>
                            <div class="form-text mt-2">Want to sell via external payment or affiliate links? Enable it in <a href="<?= url_to('admin.settings') ?>#settings-commerce">Settings → Commerce</a>.</div>
                        <?php endif; ?>
                        <?= field_error('access_type') ?>
                    </fieldset>

                    <div class="row g-3 mb-3" x-show="access === 'external'"<?= $access !== 'external' ? ' x-cloak' : '' ?>>
                        <div class="col-12">
                            <label for="field-external_url" class="form-label fw-medium">Payment or affiliate link</label>
                            <input type="url" id="field-external_url" name="external_url" maxlength="500" placeholder="https://..."
                                   value="<?= esc($value('external_url'), 'attr') ?>" class="form-control<?= invalid_class('external_url') ?>">
                            <div class="form-text">Buyers clicking the course button are sent directly to this URL without needing a student account.</div>
                            <?= field_error('external_url') ?>
                        </div>
                        <div class="col-sm-6">
                            <label for="field-external_button_text" class="form-label fw-medium">Button label <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-external_button_text" name="external_button_text" maxlength="80" placeholder="Buy now"
                                   value="<?= esc($value('external_button_text'), 'attr') ?>" class="form-control<?= invalid_class('external_button_text') ?>">
                            <div class="form-text">Defaults to “Buy now” (if priced) or “Go to course”.</div>
                            <?= field_error('external_button_text') ?>
                        </div>
                        <div class="col-sm-6 d-flex align-items-center">
                            <div class="pt-sm-4">
                                <input type="hidden" name="external_new_tab" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="field-external_new_tab"
                                           name="external_new_tab" value="1"<?= $externalTab ? ' checked' : '' ?>>
                                    <label class="form-check-label fw-medium" for="field-external_new_tab">Open link in a new tab</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3" x-show="access === 'paid' || access === 'external'"<?= $access === 'free' ? ' x-cloak' : '' ?>>
                        <div class="col-sm-6">
                            <label for="field-price" class="form-label fw-medium">
                                Price (<?= esc($defaultCurrency) ?>)
                                <span class="text-muted-ink fw-normal" x-show="access === 'external'"<?= $access !== 'external' ? ' x-cloak' : '' ?>>(optional)</span>
                            </label>
                            <input type="number" id="field-price" name="price" min="0" max="999999.99" step="0.01" inputmode="decimal"
                                   value="<?= esc($price, 'attr') ?>" class="form-control<?= invalid_class('price') ?>">
                            <div class="form-text" x-show="access === 'external'"<?= $access !== 'external' ? ' x-cloak' : '' ?>>Display price on the course card and page. Leave blank if price is shown on the external site.</div>
                            <?= field_error('price') ?>
                        </div>
                        <div class="col-sm-6">
                            <label for="field-sale_price" class="form-label fw-medium">Sale price <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="number" id="field-sale_price" name="sale_price" min="0.01" max="999999.99" step="0.01" inputmode="decimal"
                                   value="<?= esc($value('sale_price'), 'attr') ?>" class="form-control<?= invalid_class('sale_price') ?>">
                            <div class="form-text">Must be lower than the price. Leave blank for no sale.</div>
                            <?= field_error('sale_price') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="mgv-card mb-4">
                <div class="mgv-card__header">
                    <h2 class="h6 fw-semibold mb-0">Thumbnail</h2>
                </div>
                <div class="mgv-card__body" x-data="{ remove: false }">
                    <?php if ($thumb !== null): ?>
                        <img src="<?= esc($thumb, 'attr') ?>" alt="Current thumbnail" class="mgv-thumb-preview mb-3" :class="remove && 'opacity-25'">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="field-remove_thumbnail" name="remove_thumbnail" value="1" x-model="remove">
                            <label class="form-check-label" for="field-remove_thumbnail">Remove current thumbnail</label>
                        </div>
                    <?php else: ?>
                        <div class="mgv-thumb-placeholder mb-3" aria-hidden="true"><i class="bi bi-image"></i></div>
                    <?php endif; ?>

                    <label for="field-thumbnail" class="form-label fw-medium"><?= $thumb !== null ? 'Replace image' : 'Upload image' ?></label>
                    <input type="file" id="field-thumbnail" name="thumbnail" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                           class="form-control<?= invalid_class('thumbnail') ?>">
                    <div class="form-text">JPG, PNG, or WebP up to <?= esc(\App\Libraries\UploadStorage::formatKb($thumbnailKb)) ?>. A 16:9 image around 1280×720 works best.</div>
                    <?= field_error('thumbnail') ?>
                </div>
            </div>

            <?php if ($isEdit): ?>
                <div class="mgv-card mb-4">
                    <div class="mgv-card__header">
                        <h2 class="h6 fw-semibold mb-0">Visibility</h2>
                    </div>
                    <div class="mgv-card__body small">
                        <p class="mb-2">Status: <?= status_badge($course['status']) ?></p>
                        <p class="mb-2 text-secondary-ink">
                            <?= esc(number_format((int) $publishedLessons)) ?> published <?= (int) $publishedLessons === 1 ? 'lesson' : 'lessons' ?>.
                        </p>
                        <p class="mb-0 text-muted-ink">
                            <?php if ($course['status'] === 'draft'): ?>
                                <?php if (($course['access_type'] ?? '') === 'external'): ?>
                                    Drafts are hidden from visitors. Publish from the top of this page once the external link is set (lessons are optional).
                                <?php else: ?>
                                    Drafts are hidden from students. Publish from the top of this page once at least one lesson is published.
                                <?php endif; ?>
                            <?php elseif ($course['status'] === 'published'): ?>
                                This course is visible on the website.
                            <?php else: ?>
                                Archived courses are hidden from students. Enrollments and orders are kept.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <div class="mgv-card mb-4">
                <div class="mgv-card__header">
                    <h2 class="h6 fw-semibold mb-0">Page sections</h2>
                </div>
                <div class="mgv-card__body">
                    <input type="hidden" name="is_featured" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-is_featured" name="is_featured" value="1"
                               <?= $value('is_featured', '0') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-medium" for="field-is_featured">Feature on the homepage</label>
                    </div>
                    <div class="form-text mb-3">Featured courses appear in their own section on the homepage once published.</div>

                    <input type="hidden" name="show_testimonials" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-show_testimonials" name="show_testimonials" value="1"
                               <?= $value('show_testimonials', '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-medium" for="field-show_testimonials">Show testimonials on this course page</label>
                    </div>
                    <div class="form-text">Turn off to hide the before-footer testimonials section on this course page.</div>
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i><?= $isEdit ? 'Save changes' : 'Create course' ?>
                </button>
                <a href="<?= $isEdit ? url_to('admin.curriculum', (int) $course['id']) : url_to('admin.courses') ?>" class="btn btn-outline-secondary">
                    <?= $isEdit ? 'Go to curriculum' : 'Cancel' ?>
                </a>
            </div>
        </div>
    </div>
</form>

<?php if ($isEdit): ?>
    <div class="mgv-card border-danger-subtle mt-4">
        <div class="mgv-card__header">
            <h2 class="h6 fw-semibold mb-0 text-danger">Delete course</h2>
        </div>
        <div class="mgv-card__body">
            <?php if ($canDelete): ?>
                <p class="small text-secondary-ink">
                    Permanently deletes this course, its sections, lessons, thumbnail, and PDF files. This cannot be undone.
                </p>
                <form method="post" action="<?= url_to('admin.courses.delete', (int) $course['id']) ?>" class="row g-2 align-items-end"
                      x-data="{ typed: '' }">
                    <?= csrf_field() ?>
                    <div class="col-md-8">
                        <label for="field-confirm_title" class="form-label small fw-medium">Type <strong><?= esc($course['title']) ?></strong> to confirm</label>
                        <input type="text" id="field-confirm_title" name="confirm_title" class="form-control" autocomplete="off" x-model="typed">
                    </div>
                    <div class="col-md-4 d-grid">
                        <button type="submit" class="btn btn-outline-danger" :disabled="typed !== <?= esc(json_encode((string) $course['title'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), 'attr') ?>">
                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete permanently
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <p class="small text-secondary-ink mb-0">
                    This course has enrollments or orders, so it cannot be deleted. Archive it instead to hide it from students while keeping their records.
                </p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/mgv-editor.js') ?>?v=<?= (int) @filemtime(FCPATH . 'assets/js/mgv-editor.js') ?>"></script>
<?= $this->endSection() ?>
