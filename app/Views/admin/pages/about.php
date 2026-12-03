<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, string|null> $values
 */
$oldVal  = static fn (string $key, string $fallback = ''): string => (string) old($key, $values[$key] ?? $fallback, false);
$oldAttr = static fn (string $key, string $fallback = ''): string => esc($oldVal($key, $fallback), 'attr');
$isOn    = static fn (string $key, string $fallback = '1'): bool => $oldVal($key, $fallback) === '1';

$viewBtn = '<a href="' . url_to('web.about') . '" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm">'
    . '<i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>View about page</a>';
?>
<nav aria-label="Breadcrumb" class="mb-2">
    <a href="<?= url_to('admin.pages') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All pages</a>
</nav>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $viewBtn], ['saveData' => false]) ?>

<div class="row g-4">
    <div class="col-xl-10">
        <nav aria-label="About page sections" class="d-flex flex-wrap gap-2 mb-3">
            <a href="#about-story" class="btn btn-sm btn-outline-secondary">Header &amp; story</a>
            <a href="#about-sidebar" class="btn btn-sm btn-outline-secondary">Sidebar highlights</a>
            <a href="#about-mission" class="btn btn-sm btn-outline-secondary">Mission &amp; vision</a>
            <a href="#about-values" class="btn btn-sm btn-outline-secondary">Core principles</a>
            <a href="#about-cta" class="btn btn-sm btn-outline-secondary">Bottom CTA</a>
        </nav>

        <form method="post" action="<?= url_to('admin.pages.about.update') ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <!-- Header & Story -->
            <section id="about-story" class="pankh-card mb-4">
                <div class="pankh-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-info-circle me-2 text-primary" aria-hidden="true"></i>Header &amp; story</h2>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="field-about_hero_eyebrow" class="form-label fw-medium">Eyebrow badge <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-about_hero_eyebrow" name="about_hero_eyebrow" maxlength="60"
                                   value="<?= $oldAttr('about_hero_eyebrow') ?>" class="form-control<?= invalid_class('about_hero_eyebrow') ?>">
                            <?= field_error('about_hero_eyebrow') ?>
                        </div>

                        <div class="col-md-8">
                            <label for="field-about_hero_title" class="form-label fw-medium">Page heading <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-about_hero_title" name="about_hero_title" maxlength="120"
                                   placeholder="About <?= esc($appName, 'attr') ?>"
                                   value="<?= $oldAttr('about_hero_title') ?>" class="form-control<?= invalid_class('about_hero_title') ?>">
                            <div class="form-text">Leave blank to use “About <?= esc($appName) ?>”.</div>
                            <?= field_error('about_hero_title') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-about_hero_subtitle" class="form-label fw-medium">Page subtitle <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-about_hero_subtitle" name="about_hero_subtitle" maxlength="250"
                                   placeholder="<?= esc($appTagline, 'attr') ?>"
                                   value="<?= $oldAttr('about_hero_subtitle') ?>" class="form-control<?= invalid_class('about_hero_subtitle') ?>">
                            <div class="form-text">Leave blank to fall back to your website tagline.</div>
                            <?= field_error('about_hero_subtitle') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-about_story_title" class="form-label fw-medium">Story heading <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-about_story_title" name="about_story_title" maxlength="100"
                                   value="<?= $oldAttr('about_story_title') ?>" class="form-control<?= invalid_class('about_story_title') ?>">
                            <?= field_error('about_story_title') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-about_content" class="form-label fw-medium">About text</label>
                            <textarea id="field-about_content" name="about_content" rows="7" maxlength="5000"
                                      class="form-control<?= invalid_class('about_content') ?>"><?= esc($oldVal('about_content')) ?></textarea>
                            <div class="form-text">Plain text. Leave a blank line between paragraphs.</div>
                            <?= field_error('about_content') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-about_story_image" class="form-label fw-medium">Story image <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <?php if (! empty($storyImageUrl)): ?>
                                <div id="about-story-current" class="d-flex flex-wrap align-items-center gap-3 mb-2 p-2 border rounded bg-light">
                                    <img id="about-story-preview" src="<?= esc($storyImageUrl, 'attr') ?>" alt="Current story image" class="rounded border object-fit-cover" style="max-width: 180px; max-height: 112px;">
                                    <div class="d-flex flex-column gap-2">
                                        <button type="button" id="about-story-recrop-btn" class="btn btn-sm btn-outline-primary align-self-start" data-src="<?= esc($storyImageUrl, 'attr') ?>">
                                            <i class="bi bi-crop me-1" aria-hidden="true"></i>Crop current image
                                        </button>
                                        <div class="form-check mb-0">
                                            <input class="form-check-input" type="checkbox" id="field-remove_about_story_image" name="remove_about_story_image" value="1">
                                            <label class="form-check-label small" for="field-remove_about_story_image">Remove current image</label>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div id="about-story-current" class="d-none align-items-center gap-3 mb-2 p-2 border rounded bg-light">
                                    <img id="about-story-preview" src="" alt="Cropped story image preview" class="rounded border object-fit-cover" style="max-width: 180px; max-height: 112px;">
                                    <span class="small text-success fw-medium"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>Cropped preview ready — save the page to upload.</span>
                                </div>
                            <?php endif; ?>

                            <input type="file" id="field-about_story_image" name="about_story_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                   class="form-control<?= invalid_class('about_story_image') ?>">
                            <div class="form-text">JPG, PNG, or WebP up to <?= esc(\App\Libraries\UploadStorage::formatKb((int) ($storyImageMaxKb ?? 2048))) ?>. After choosing an image, use the cropper below to frame how it appears on the About page.</div>
                            <?= field_error('about_story_image') ?>

                            <div id="about-cropper-box" class="d-none mt-3 p-3 border rounded bg-body-tertiary">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                    <span class="small fw-semibold"><i class="bi bi-crop me-1 text-primary" aria-hidden="true"></i>Crop &amp; frame image</span>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Crop aspect ratio">
                                        <button type="button" class="btn btn-outline-secondary active" data-crop-ratio="1.6">16:10</button>
                                        <button type="button" class="btn btn-outline-secondary" data-crop-ratio="1.3333333">4:3</button>
                                        <button type="button" class="btn btn-outline-secondary" data-crop-ratio="1">1:1</button>
                                        <button type="button" class="btn btn-outline-secondary" data-crop-ratio="NaN">Free</button>
                                    </div>
                                </div>

                                <div class="pankh-cropper-stage mb-2">
                                    <img id="about-cropper-img" src="" alt="Crop preview">
                                </div>

                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <div class="btn-group btn-group-sm" role="group" aria-label="Crop adjustments">
                                        <button type="button" class="btn btn-outline-secondary" id="about-crop-zoom-in" title="Zoom in"><i class="bi bi-zoom-in" aria-hidden="true"></i></button>
                                        <button type="button" class="btn btn-outline-secondary" id="about-crop-zoom-out" title="Zoom out"><i class="bi bi-zoom-out" aria-hidden="true"></i></button>
                                        <button type="button" class="btn btn-outline-secondary" id="about-crop-rotate" title="Rotate 90°"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
                                        <button type="button" class="btn btn-outline-secondary" id="about-crop-reset" title="Reset"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="about-crop-cancel">Cancel</button>
                                        <button type="button" class="btn btn-sm btn-primary" id="about-crop-apply">
                                            <i class="bi bi-check2 me-1" aria-hidden="true"></i>Apply crop
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div id="about-crop-status" class="small text-success mt-2 d-none">
                                <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Crop applied. Click <strong>Save about page</strong> below to upload.
                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <h3 class="h6 fw-semibold mb-3">Action buttons</h3>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="field-about_primary_cta_label" class="form-label fw-medium">Primary button label</label>
                            <input type="text" id="field-about_primary_cta_label" name="about_primary_cta_label" maxlength="50"
                                   value="<?= $oldAttr('about_primary_cta_label') ?>" class="form-control<?= invalid_class('about_primary_cta_label') ?>">
                            <div class="form-text">Leave blank to hide.</div>
                            <?= field_error('about_primary_cta_label') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-about_primary_cta_url" class="form-label fw-medium">Primary button link</label>
                            <input type="text" id="field-about_primary_cta_url" name="about_primary_cta_url" maxlength="255" placeholder="/courses"
                                   value="<?= $oldAttr('about_primary_cta_url') ?>" class="form-control<?= invalid_class('about_primary_cta_url') ?>">
                            <?= field_error('about_primary_cta_url') ?>
                        </div>

                        <div class="col-md-5">
                            <label for="field-about_secondary_cta_label" class="form-label fw-medium">Secondary button label</label>
                            <input type="text" id="field-about_secondary_cta_label" name="about_secondary_cta_label" maxlength="50"
                                   value="<?= $oldAttr('about_secondary_cta_label') ?>" class="form-control<?= invalid_class('about_secondary_cta_label') ?>">
                            <div class="form-text">Leave blank to hide.</div>
                            <?= field_error('about_secondary_cta_label') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-about_secondary_cta_url" class="form-label fw-medium">Secondary button link</label>
                            <input type="text" id="field-about_secondary_cta_url" name="about_secondary_cta_url" maxlength="255" placeholder="/contact"
                                   value="<?= $oldAttr('about_secondary_cta_url') ?>" class="form-control<?= invalid_class('about_secondary_cta_url') ?>">
                            <?= field_error('about_secondary_cta_url') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Sidebar Card -->
            <section id="about-sidebar" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-layout-sidebar-reverse me-2 text-primary" aria-hidden="true"></i>Sidebar highlights card</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="about_show_sidebar" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-about_show_sidebar" name="about_show_sidebar" value="1"<?= $isOn('about_show_sidebar') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-about_show_sidebar">Show sidebar</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="mb-3">
                        <label for="field-about_sidebar_title" class="form-label fw-medium">Sidebar heading</label>
                        <input type="text" id="field-about_sidebar_title" name="about_sidebar_title" maxlength="100"
                               value="<?= $oldAttr('about_sidebar_title') ?>" class="form-control<?= invalid_class('about_sidebar_title') ?>">
                        <?= field_error('about_sidebar_title') ?>
                    </div>

                    <div class="row g-3 mb-3">
                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <div class="col-md-4">
                                <div class="p-3 bg-light border rounded h-100">
                                    <label for="field-about_highlight_<?= $i ?>_title" class="form-label fw-medium">Highlight <?= $i ?> title</label>
                                    <input type="text" id="field-about_highlight_<?= $i ?>_title" name="about_highlight_<?= $i ?>_title" maxlength="80"
                                           value="<?= $oldAttr('about_highlight_' . $i . '_title') ?>" class="form-control mb-2<?= invalid_class('about_highlight_' . $i . '_title') ?>">
                                    <?= field_error('about_highlight_' . $i . '_title') ?>

                                    <label for="field-about_highlight_<?= $i ?>_text" class="form-label small text-muted-ink">Description</label>
                                    <textarea id="field-about_highlight_<?= $i ?>_text" name="about_highlight_<?= $i ?>_text" rows="2" maxlength="220"
                                              class="form-control form-control-sm<?= invalid_class('about_highlight_' . $i . '_text') ?>"><?= esc($oldVal('about_highlight_' . $i . '_text')) ?></textarea>
                                    <?= field_error('about_highlight_' . $i . '_text') ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <div class="form-check form-switch">
                        <input type="hidden" name="about_show_stats" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-about_show_stats" name="about_show_stats" value="1"<?= $isOn('about_show_stats') ? ' checked' : '' ?>>
                        <label class="form-check-label fw-medium" for="field-about_show_stats">Show published course &amp; lesson counts in sidebar</label>
                    </div>
                </div>
            </section>

            <!-- Mission & Vision -->
            <section id="about-mission" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-compass me-2 text-primary" aria-hidden="true"></i>Mission &amp; vision</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="about_show_mission" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-about_show_mission" name="about_show_mission" value="1"<?= $isOn('about_show_mission') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-about_show_mission">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="field-about_mission_eyebrow" class="form-label fw-medium">Eyebrow</label>
                            <input type="text" id="field-about_mission_eyebrow" name="about_mission_eyebrow" maxlength="60"
                                   value="<?= $oldAttr('about_mission_eyebrow') ?>" class="form-control<?= invalid_class('about_mission_eyebrow') ?>">
                            <?= field_error('about_mission_eyebrow') ?>
                        </div>
                        <div class="col-md-8">
                            <label for="field-about_mission_title" class="form-label fw-medium">Section heading</label>
                            <input type="text" id="field-about_mission_title" name="about_mission_title" maxlength="120"
                                   value="<?= $oldAttr('about_mission_title') ?>" class="form-control<?= invalid_class('about_mission_title') ?>">
                            <?= field_error('about_mission_title') ?>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="p-3 bg-light border rounded h-100">
                                <label for="field-about_mission_card_title" class="form-label fw-medium">Mission card title</label>
                                <input type="text" id="field-about_mission_card_title" name="about_mission_card_title" maxlength="80"
                                       value="<?= $oldAttr('about_mission_card_title') ?>" class="form-control mb-2<?= invalid_class('about_mission_card_title') ?>">
                                <?= field_error('about_mission_card_title') ?>

                                <label for="field-about_mission_card_text" class="form-label small text-muted-ink">Description</label>
                                <textarea id="field-about_mission_card_text" name="about_mission_card_text" rows="3" maxlength="400"
                                          class="form-control form-control-sm<?= invalid_class('about_mission_card_text') ?>"><?= esc($oldVal('about_mission_card_text')) ?></textarea>
                                <?= field_error('about_mission_card_text') ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 bg-light border rounded h-100">
                                <label for="field-about_vision_card_title" class="form-label fw-medium">Vision card title</label>
                                <input type="text" id="field-about_vision_card_title" name="about_vision_card_title" maxlength="80"
                                       value="<?= $oldAttr('about_vision_card_title') ?>" class="form-control mb-2<?= invalid_class('about_vision_card_title') ?>">
                                <?= field_error('about_vision_card_title') ?>

                                <label for="field-about_vision_card_text" class="form-label small text-muted-ink">Description</label>
                                <textarea id="field-about_vision_card_text" name="about_vision_card_text" rows="3" maxlength="400"
                                          class="form-control form-control-sm<?= invalid_class('about_vision_card_text') ?>"><?= esc($oldVal('about_vision_card_text')) ?></textarea>
                                <?= field_error('about_vision_card_text') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Core Principles / Values -->
            <section id="about-values" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-award me-2 text-primary" aria-hidden="true"></i>Core principles</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="about_show_values" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-about_show_values" name="about_show_values" value="1"<?= $isOn('about_show_values') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-about_show_values">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="field-about_values_eyebrow" class="form-label fw-medium">Eyebrow</label>
                            <input type="text" id="field-about_values_eyebrow" name="about_values_eyebrow" maxlength="60"
                                   value="<?= $oldAttr('about_values_eyebrow') ?>" class="form-control<?= invalid_class('about_values_eyebrow') ?>">
                            <?= field_error('about_values_eyebrow') ?>
                        </div>
                        <div class="col-md-8">
                            <label for="field-about_values_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-about_values_title" name="about_values_title" maxlength="120"
                                   value="<?= $oldAttr('about_values_title') ?>" class="form-control<?= invalid_class('about_values_title') ?>">
                            <?= field_error('about_values_title') ?>
                        </div>
                        <div class="col-12">
                            <label for="field-about_values_subtitle" class="form-label fw-medium">Subtitle</label>
                            <input type="text" id="field-about_values_subtitle" name="about_values_subtitle" maxlength="250"
                                   value="<?= $oldAttr('about_values_subtitle') ?>" class="form-control<?= invalid_class('about_values_subtitle') ?>">
                            <?= field_error('about_values_subtitle') ?>
                        </div>
                    </div>

                    <div class="row g-3">
                        <?php for ($i = 1; $i <= 4; $i++): ?>
                            <div class="col-md-6">
                                <div class="p-3 bg-light border rounded h-100">
                                    <label for="field-about_value_<?= $i ?>_title" class="form-label fw-medium">Principle <?= $i ?> title</label>
                                    <input type="text" id="field-about_value_<?= $i ?>_title" name="about_value_<?= $i ?>_title" maxlength="80"
                                           value="<?= $oldAttr('about_value_' . $i . '_title') ?>" class="form-control mb-2<?= invalid_class('about_value_' . $i . '_title') ?>">
                                    <?= field_error('about_value_' . $i . '_title') ?>

                                    <label for="field-about_value_<?= $i ?>_text" class="form-label small text-muted-ink">Description</label>
                                    <textarea id="field-about_value_<?= $i ?>_text" name="about_value_<?= $i ?>_text" rows="2" maxlength="220"
                                              class="form-control form-control-sm<?= invalid_class('about_value_' . $i . '_text') ?>"><?= esc($oldVal('about_value_' . $i . '_text')) ?></textarea>
                                    <?= field_error('about_value_' . $i . '_text') ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </section>

            <!-- Bottom CTA Banner -->
            <section id="about-cta" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-megaphone me-2 text-primary" aria-hidden="true"></i>Bottom call-to-action banner</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="about_show_cta" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-about_show_cta" name="about_show_cta" value="1"<?= $isOn('about_show_cta') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-about_show_cta">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="field-about_cta_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-about_cta_title" name="about_cta_title" maxlength="120"
                                   value="<?= $oldAttr('about_cta_title') ?>" class="form-control<?= invalid_class('about_cta_title') ?>">
                            <?= field_error('about_cta_title') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-about_cta_text" class="form-label fw-medium">Subtitle</label>
                            <input type="text" id="field-about_cta_text" name="about_cta_text" maxlength="250"
                                   value="<?= $oldAttr('about_cta_text') ?>" class="form-control<?= invalid_class('about_cta_text') ?>">
                            <?= field_error('about_cta_text') ?>
                        </div>
                        <div class="col-md-5">
                            <label for="field-about_cta_button_label" class="form-label fw-medium">Primary button label</label>
                            <input type="text" id="field-about_cta_button_label" name="about_cta_button_label" maxlength="50"
                                   value="<?= $oldAttr('about_cta_button_label') ?>" class="form-control<?= invalid_class('about_cta_button_label') ?>">
                            <?= field_error('about_cta_button_label') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-about_cta_button_url" class="form-label fw-medium">Primary button link</label>
                            <input type="text" id="field-about_cta_button_url" name="about_cta_button_url" maxlength="255" placeholder="/courses"
                                   value="<?= $oldAttr('about_cta_button_url') ?>" class="form-control<?= invalid_class('about_cta_button_url') ?>">
                            <?= field_error('about_cta_button_url') ?>
                        </div>
                        <div class="col-md-5">
                            <label for="field-about_cta_secondary_label" class="form-label fw-medium">Secondary button label <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-about_cta_secondary_label" name="about_cta_secondary_label" maxlength="50"
                                   value="<?= $oldAttr('about_cta_secondary_label') ?>" class="form-control<?= invalid_class('about_cta_secondary_label') ?>">
                            <?= field_error('about_cta_secondary_label') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-about_cta_secondary_url" class="form-label fw-medium">Secondary button link <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-about_cta_secondary_url" name="about_cta_secondary_url" maxlength="255" placeholder="/contact"
                                   value="<?= $oldAttr('about_cta_secondary_url') ?>" class="form-control<?= invalid_class('about_cta_secondary_url') ?>">
                            <?= field_error('about_cta_secondary_url') ?>
                        </div>
                    </div>
                </div>
            </section>

            <section class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-chat-quote me-2 text-primary" aria-hidden="true"></i>Testimonials section</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="about_show_testimonials" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-about_show_testimonials" name="about_show_testimonials" value="1"<?= $isOn('about_show_testimonials') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-about_show_testimonials">Show on About page</label>
                    </div>
                </div>
                <div class="pankh-card__body small text-secondary-ink">
                    Toggle off to hide the before-footer testimonials section on the About page.
                </div>
            </section>

            <div class="d-flex justify-content-end mb-4">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save about page
                </button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css">
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var fileInput   = document.getElementById('field-about_story_image');
    var cropBox     = document.getElementById('about-cropper-box');
    var cropImg     = document.getElementById('about-cropper-img');
    var previewBox  = document.getElementById('about-story-current');
    var previewImg  = document.getElementById('about-story-preview');
    var statusEl    = document.getElementById('about-crop-status');
    var recropBtn   = document.getElementById('about-story-recrop-btn');
    var removeCheck = document.getElementById('field-remove_about_story_image');
    var form        = fileInput ? fileInput.closest('form') : null;

    if (!fileInput || !cropBox || !cropImg || typeof Cropper === 'undefined') {
        return;
    }

    var cropper      = null;
    var activeRatio  = 1.6;
    var sourceMime   = 'image/jpeg';
    var sourceExt    = 'jpg';
    var submitting   = false;

    function destroyCropper() {
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }
        cropImg.onload = null;
    }

    function openCropper(src, mime) {
        destroyCropper();
        sourceMime = mime === 'image/png' ? 'image/png' : 'image/jpeg';
        sourceExt  = sourceMime === 'image/png' ? 'png' : 'jpg';

        cropBox.classList.remove('d-none');
        statusEl.classList.add('d-none');

        cropImg.onload = function () {
            cropImg.onload = null;
            if (cropper) {
                cropper.destroy();
            }
            cropper = new Cropper(cropImg, {
                aspectRatio: activeRatio,
                viewMode: 1,
                autoCropArea: 0.95,
                responsive: true,
                background: false,
            });
        };

        cropImg.src = src;
        if (cropImg.complete && cropImg.naturalWidth > 0 && cropImg.onload) {
            cropImg.onload();
        }
    }

    function applyCrop(onDone) {
        if (!cropper) {
            if (onDone) onDone();
            return;
        }

        var canvas = cropper.getCroppedCanvas({
            maxWidth: 1280,
            maxHeight: 1280,
            imageSmoothingEnabled: true,
            imageSmoothingQuality: 'high',
        });

        if (!canvas) {
            if (onDone) onDone();
            return;
        }

        canvas.toBlob(function (blob) {
            if (blob && typeof DataTransfer !== 'undefined') {
                var croppedFile = new File([blob], 'about-story.' + sourceExt, {
                    type: sourceMime,
                    lastModified: Date.now(),
                });
                var dt = new DataTransfer();
                dt.items.add(croppedFile);
                fileInput.files = dt.files;

                if (previewImg && previewBox) {
                    previewImg.src = canvas.toDataURL(sourceMime, 0.9);
                    previewBox.classList.remove('d-none');
                    previewBox.classList.add('d-flex');
                }
                if (removeCheck) {
                    removeCheck.checked = false;
                }
                statusEl.classList.remove('d-none');
            }

            destroyCropper();
            cropBox.classList.add('d-none');
            if (onDone) onDone();
        }, sourceMime, 0.9);
    }

    fileInput.addEventListener('change', function () {
        var file = fileInput.files && fileInput.files[0];
        if (!file || !file.type.startsWith('image/')) {
            destroyCropper();
            cropBox.classList.add('d-none');
            return;
        }
        var reader = new FileReader();
        reader.onload = function (ev) {
            if (ev.target && typeof ev.target.result === 'string') {
                openCropper(ev.target.result, file.type);
            }
        };
        reader.readAsDataURL(file);
    });

    if (recropBtn) {
        recropBtn.addEventListener('click', function () {
            var url = recropBtn.getAttribute('data-src');
            if (url) {
                openCropper(url, 'image/jpeg');
            }
        });
    }

    cropBox.querySelectorAll('[data-crop-ratio]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            cropBox.querySelectorAll('[data-crop-ratio]').forEach(function (b) {
                b.classList.remove('active');
            });
            btn.classList.add('active');
            var raw = btn.getAttribute('data-crop-ratio');
            activeRatio = raw === 'NaN' ? NaN : parseFloat(raw);
            if (cropper) {
                cropper.setAspectRatio(activeRatio);
            }
        });
    });

    document.getElementById('about-crop-zoom-in').addEventListener('click', function () {
        if (cropper) cropper.zoom(0.1);
    });
    document.getElementById('about-crop-zoom-out').addEventListener('click', function () {
        if (cropper) cropper.zoom(-0.1);
    });
    document.getElementById('about-crop-rotate').addEventListener('click', function () {
        if (cropper) cropper.rotate(90);
    });
    document.getElementById('about-crop-reset').addEventListener('click', function () {
        if (cropper) cropper.reset();
    });
    document.getElementById('about-crop-cancel').addEventListener('click', function () {
        destroyCropper();
        cropBox.classList.add('d-none');
    });
    document.getElementById('about-crop-apply').addEventListener('click', function () {
        applyCrop();
    });

    if (form) {
        form.addEventListener('submit', function (e) {
            if (cropper && !submitting) {
                e.preventDefault();
                submitting = true;
                applyCrop(function () {
                    form.submit();
                });
            }
        });
    }
});
</script>
<?= $this->endSection() ?>
