<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, string|null> $values
 */
$oldVal  = static fn (string $key, string $fallback = ''): string => (string) old($key, $values[$key] ?? $fallback, false);
$oldAttr = static fn (string $key, string $fallback = ''): string => esc($oldVal($key, $fallback), 'attr');
$isOn    = static fn (string $key, string $fallback = '1'): bool => $oldVal($key, $fallback) === '1';

$viewHomeBtn = '<a href="' . url_to('web.home') . '" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm">'
    . '<i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>View homepage</a>';
?>
<nav aria-label="Breadcrumb" class="mb-2">
    <a href="<?= url_to('admin.pages') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All pages</a>
</nav>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $viewHomeBtn], ['saveData' => false]) ?>

<div class="row g-4">
    <div class="col-xl-10">
        <nav aria-label="Homepage sections" class="d-flex flex-wrap gap-2 mb-3">
            <a href="#home-hero" class="btn btn-sm btn-outline-secondary">Hero</a>
            <a href="#home-stats" class="btn btn-sm btn-outline-secondary">Stats bar</a>
            <a href="#home-featured" class="btn btn-sm btn-outline-secondary">Featured courses</a>
            <a href="#home-recent" class="btn btn-sm btn-outline-secondary">Recent courses</a>
            <a href="#home-why" class="btn btn-sm btn-outline-secondary">Features</a>
            <a href="#home-how" class="btn btn-sm btn-outline-secondary">How it works</a>
            <a href="#home-cta" class="btn btn-sm btn-outline-secondary">Bottom CTA</a>
        </nav>

        <form method="post" action="<?= url_to('admin.homepage.update') ?>" novalidate>
            <?= csrf_field() ?>

            <!-- Hero -->
            <section id="home-hero" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-stars me-2 text-primary" aria-hidden="true"></i>Hero section</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_hero_show_course" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_hero_show_course" name="home_hero_show_course" value="1"<?= $isOn('home_hero_show_course') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_hero_show_course">Show course card</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="field-home_hero_eyebrow" class="form-label fw-medium">Eyebrow badge <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-home_hero_eyebrow" name="home_hero_eyebrow" maxlength="80"
                                   value="<?= $oldAttr('home_hero_eyebrow') ?>" class="form-control<?= invalid_class('home_hero_eyebrow') ?>">
                            <div class="form-text">Small pill above the headline. Leave blank to hide.</div>
                            <?= field_error('home_hero_eyebrow') ?>
                        </div>

                        <div class="col-md-7">
                            <label for="field-hero_title" class="form-label fw-medium">Headline <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-hero_title" name="hero_title" maxlength="120"
                                   value="<?= $oldAttr('hero_title') ?>" class="form-control<?= invalid_class('hero_title') ?>">
                            <div class="form-text">Leave blank to fall back to your website tagline.</div>
                            <?= field_error('hero_title') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-hero_subtitle" class="form-label fw-medium">Introduction text</label>
                            <textarea id="field-hero_subtitle" name="hero_subtitle" rows="4"
                                      class="form-control<?= invalid_class('hero_subtitle') ?>"><?= esc($oldVal('hero_subtitle')) ?></textarea>
                            <?= field_error('hero_subtitle') ?>
                        </div>

                        <div class="col-md-5">
                            <label for="field-home_hero_cta_label" class="form-label fw-medium">Primary button label</label>
                            <input type="text" id="field-home_hero_cta_label" name="home_hero_cta_label" maxlength="50"
                                   value="<?= $oldAttr('home_hero_cta_label') ?>" class="form-control<?= invalid_class('home_hero_cta_label') ?>">
                            <div class="form-text">Leave blank to hide the primary button.</div>
                            <?= field_error('home_hero_cta_label') ?>
                        </div>

                        <div class="col-md-7">
                            <label for="field-home_hero_cta_url" class="form-label fw-medium">Primary button link</label>
                            <input type="text" id="field-home_hero_cta_url" name="home_hero_cta_url" maxlength="255" placeholder="/courses"
                                   value="<?= $oldAttr('home_hero_cta_url') ?>" class="form-control<?= invalid_class('home_hero_cta_url') ?>">
                            <div class="form-text">Internal path such as <code>/courses</code> or a full <code>https://</code> URL.</div>
                            <?= field_error('home_hero_cta_url') ?>
                        </div>

                        <?php
                        $trustMax      = \App\Services\SettingsService::HERO_TRUST_MAX;
                        $trustErrors   = validation_errors();
                        $trustInitial  = [];
                        $trustLast     = 0;
                        for ($i = 1; $i <= $trustMax; $i++) {
                            $trustLabel = $oldVal('home_hero_trust_' . $i);
                            $trustValue = $oldVal('home_hero_trust_' . $i . '_value');
                            $labelError = (string) ($trustErrors['home_hero_trust_' . $i] ?? '');
                            $valueError = (string) ($trustErrors['home_hero_trust_' . $i . '_value'] ?? '');
                            $trustInitial[] = [
                                'label'      => $trustLabel,
                                'value'      => $trustValue,
                                'labelError' => $labelError,
                                'valueError' => $valueError,
                            ];
                            if ($trustLabel !== '' || $trustValue !== '' || $labelError !== '' || $valueError !== '') {
                                $trustLast = $i;
                            }
                        }
                        $trustInitial = array_slice($trustInitial, 0, max(1, $trustLast));
                        $trustJson    = json_encode($trustInitial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE);
                        ?>
                        <div class="col-12"
                             x-data='heroTrustHighlights(<?= $trustJson ?>, <?= (int) $trustMax ?>)'
                             x-cloak>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <h3 class="h6 fw-semibold mb-0">Highlight counters</h3>
                                <span class="small text-muted-ink" x-text="items.length + ' of ' + max"></span>
                            </div>
                            <p class="small text-muted-ink mb-3">Add up to <?= (int) $trustMax ?> boxes. A number that starts with digits counts up, such as 100% or 24/7. A box with a blank label is hidden.</p>

                            <template x-for="(item, index) in items" :key="item.key">
                                <div class="border rounded p-3 mb-3 bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-medium small">Highlight <span x-text="index + 1"></span></span>
                                        <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0"
                                                @click="remove(index)"
                                                :aria-label="'Remove highlight ' + (index + 1)">
                                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Remove
                                        </button>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-8">
                                            <label class="form-label fw-medium" :for="'field-home_hero_trust_' + (index + 1)">Label</label>
                                            <input type="text" class="form-control"
                                                   :id="'field-home_hero_trust_' + (index + 1)"
                                                   :name="'home_hero_trust_' + (index + 1)"
                                                   :class="item.labelError ? 'is-invalid' : ''"
                                                   x-model="item.label">
                                            <div class="invalid-feedback d-block" x-show="item.labelError" x-text="item.labelError"></div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label fw-medium" :for="'field-home_hero_trust_' + (index + 1) + '_value'">Number</label>
                                            <input type="text" maxlength="20" class="form-control" placeholder="100%"
                                                   :id="'field-home_hero_trust_' + (index + 1) + '_value'"
                                                   :name="'home_hero_trust_' + (index + 1) + '_value'"
                                                   :class="item.valueError ? 'is-invalid' : ''"
                                                   x-model="item.value">
                                            <div class="invalid-feedback d-block" x-show="item.valueError" x-text="item.valueError"></div>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <template x-for="slot in emptySlots" :key="'unused-' + slot">
                                <span>
                                    <input type="hidden" :name="'home_hero_trust_' + slot" value="">
                                    <input type="hidden" :name="'home_hero_trust_' + slot + '_value'" value="">
                                </span>
                            </template>

                            <button type="button" class="btn btn-outline-primary btn-sm" @click="add()" x-show="items.length < max">
                                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add highlight
                            </button>
                            <p class="small text-muted-ink mb-0" x-show="items.length >= max" x-cloak>Maximum of <?= (int) $trustMax ?> highlights.</p>
                        </div>

                        <div class="col-12">
                            <label for="field-home_hero_trust_note" class="form-label fw-medium">Description below highlights</label>
                            <textarea id="field-home_hero_trust_note" name="home_hero_trust_note" rows="2" maxlength="220"
                                      class="form-control<?= invalid_class('home_hero_trust_note') ?>"><?= esc($oldVal('home_hero_trust_note')) ?></textarea>
                            <div class="form-text">One or two lines shown under the highlight counters. Leave blank to hide.</div>
                            <?= field_error('home_hero_trust_note') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-home_hero_showcase_label" class="form-label fw-medium">Featured card badge</label>
                            <input type="text" id="field-home_hero_showcase_label" name="home_hero_showcase_label" maxlength="50"
                                   value="<?= $oldAttr('home_hero_showcase_label') ?>" class="form-control<?= invalid_class('home_hero_showcase_label') ?>">
                            <div class="form-text">Label above the course card on the right. Turn off Show course card to hide that card and let the headline and introduction use the full width.</div>
                            <?= field_error('home_hero_showcase_label') ?>
                        </div>
                    </div>

                    <hr class="my-4">
                    <h3 class="h6 fw-semibold mb-1">Fallback hero panel</h3>
                    <p class="small text-muted-ink mb-3">Shown on the right side of the hero only when no featured or recent courses are published yet.</p>

                    <div class="row g-3">
                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <div class="col-md-4">
                                <label for="field-home_hero_panel_<?= $i ?>_title" class="form-label fw-medium">Item <?= $i ?> title</label>
                                <input type="text" id="field-home_hero_panel_<?= $i ?>_title" name="home_hero_panel_<?= $i ?>_title" maxlength="80"
                                       value="<?= $oldAttr('home_hero_panel_' . $i . '_title') ?>" class="form-control mb-2<?= invalid_class('home_hero_panel_' . $i . '_title') ?>">
                                <?= field_error('home_hero_panel_' . $i . '_title') ?>

                                <label for="field-home_hero_panel_<?= $i ?>_text" class="form-label small text-muted-ink">Item <?= $i ?> description</label>
                                <textarea id="field-home_hero_panel_<?= $i ?>_text" name="home_hero_panel_<?= $i ?>_text" rows="2" maxlength="200"
                                          class="form-control form-control-sm<?= invalid_class('home_hero_panel_' . $i . '_text') ?>"><?= esc($oldVal('home_hero_panel_' . $i . '_text')) ?></textarea>
                                <?= field_error('home_hero_panel_' . $i . '_text') ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </section>

            <!-- Stats Bar -->
            <section id="home-stats" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-bar-chart me-2 text-primary" aria-hidden="true"></i>Stats bar</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_show_stats" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_show_stats" name="home_show_stats" value="1"<?= $isOn('home_show_stats') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_show_stats">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <p class="small text-muted-ink mb-3">Automatically shows published course and lesson counts when courses exist, alongside two customizable highlights.</p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="field-home_stat_3_text" class="form-label fw-medium">Highlight 1</label>
                            <input type="text" id="field-home_stat_3_text" name="home_stat_3_text" maxlength="80"
                                   value="<?= $oldAttr('home_stat_3_text') ?>" class="form-control<?= invalid_class('home_stat_3_text') ?>">
                            <?= field_error('home_stat_3_text') ?>
                        </div>
                        <div class="col-md-6">
                            <label for="field-home_stat_4_text" class="form-label fw-medium">Highlight 2</label>
                            <input type="text" id="field-home_stat_4_text" name="home_stat_4_text" maxlength="80"
                                   value="<?= $oldAttr('home_stat_4_text') ?>" class="form-control<?= invalid_class('home_stat_4_text') ?>">
                            <?= field_error('home_stat_4_text') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Featured Courses -->
            <section id="home-featured" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-star me-2 text-primary" aria-hidden="true"></i>Featured courses</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_show_featured" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_show_featured" name="home_show_featured" value="1"<?= $isOn('home_show_featured') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_show_featured">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="field-home_featured_eyebrow" class="form-label fw-medium">Eyebrow</label>
                            <input type="text" id="field-home_featured_eyebrow" name="home_featured_eyebrow" maxlength="60"
                                   value="<?= $oldAttr('home_featured_eyebrow') ?>" class="form-control<?= invalid_class('home_featured_eyebrow') ?>">
                            <?= field_error('home_featured_eyebrow') ?>
                        </div>
                        <div class="col-md-4">
                            <label for="field-home_featured_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-home_featured_title" name="home_featured_title" maxlength="120"
                                   value="<?= $oldAttr('home_featured_title') ?>" class="form-control<?= invalid_class('home_featured_title') ?>">
                            <?= field_error('home_featured_title') ?>
                        </div>
                        <div class="col-md-4">
                            <label for="field-home_featured_button" class="form-label fw-medium">Button label</label>
                            <input type="text" id="field-home_featured_button" name="home_featured_button" maxlength="50"
                                   value="<?= $oldAttr('home_featured_button') ?>" class="form-control<?= invalid_class('home_featured_button') ?>">
                            <?= field_error('home_featured_button') ?>
                        </div>
                        <div class="col-12">
                            <label for="field-home_featured_subtitle" class="form-label fw-medium">Subtitle</label>
                            <input type="text" id="field-home_featured_subtitle" name="home_featured_subtitle" maxlength="200"
                                   value="<?= $oldAttr('home_featured_subtitle') ?>" class="form-control<?= invalid_class('home_featured_subtitle') ?>">
                            <?= field_error('home_featured_subtitle') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Recently Published Courses -->
            <section id="home-recent" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-clock-history me-2 text-primary" aria-hidden="true"></i>Recently published courses</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_show_recent" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_show_recent" name="home_show_recent" value="1"<?= $isOn('home_show_recent', '0') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_show_recent">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="field-home_recent_eyebrow" class="form-label fw-medium">Eyebrow</label>
                            <input type="text" id="field-home_recent_eyebrow" name="home_recent_eyebrow" maxlength="60"
                                   value="<?= $oldAttr('home_recent_eyebrow') ?>" class="form-control<?= invalid_class('home_recent_eyebrow') ?>">
                            <?= field_error('home_recent_eyebrow') ?>
                        </div>
                        <div class="col-md-4">
                            <label for="field-home_recent_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-home_recent_title" name="home_recent_title" maxlength="120"
                                   value="<?= $oldAttr('home_recent_title') ?>" class="form-control<?= invalid_class('home_recent_title') ?>">
                            <?= field_error('home_recent_title') ?>
                        </div>
                        <div class="col-md-4">
                            <label for="field-home_recent_button" class="form-label fw-medium">Button label</label>
                            <input type="text" id="field-home_recent_button" name="home_recent_button" maxlength="50"
                                   value="<?= $oldAttr('home_recent_button') ?>" class="form-control<?= invalid_class('home_recent_button') ?>">
                            <?= field_error('home_recent_button') ?>
                        </div>
                        <div class="col-12">
                            <label for="field-home_recent_subtitle" class="form-label fw-medium">Subtitle</label>
                            <input type="text" id="field-home_recent_subtitle" name="home_recent_subtitle" maxlength="200"
                                   value="<?= $oldAttr('home_recent_subtitle') ?>" class="form-control<?= invalid_class('home_recent_subtitle') ?>">
                            <?= field_error('home_recent_subtitle') ?>
                        </div>
                    </div>

                    <hr class="my-4">
                    <h3 class="h6 fw-semibold mb-1">Empty catalog message</h3>
                    <p class="small text-muted-ink mb-3">Shown when no courses are published yet.</p>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="field-home_empty_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-home_empty_title" name="home_empty_title" maxlength="120"
                                   value="<?= $oldAttr('home_empty_title') ?>" class="form-control<?= invalid_class('home_empty_title') ?>">
                            <?= field_error('home_empty_title') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-home_empty_text" class="form-label fw-medium">Description</label>
                            <input type="text" id="field-home_empty_text" name="home_empty_text" maxlength="250"
                                   value="<?= $oldAttr('home_empty_text') ?>" class="form-control<?= invalid_class('home_empty_text') ?>">
                            <?= field_error('home_empty_text') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Features / Why learn here -->
            <section id="home-why" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-grid-1x2 me-2 text-primary" aria-hidden="true"></i>Features section</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_show_why" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_show_why" name="home_show_why" value="1"<?= $isOn('home_show_why') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_show_why">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="field-home_why_eyebrow" class="form-label fw-medium">Eyebrow</label>
                            <input type="text" id="field-home_why_eyebrow" name="home_why_eyebrow" maxlength="60"
                                   value="<?= $oldAttr('home_why_eyebrow') ?>" class="form-control<?= invalid_class('home_why_eyebrow') ?>">
                            <?= field_error('home_why_eyebrow') ?>
                        </div>
                        <div class="col-md-8">
                            <label for="field-home_why_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-home_why_title" name="home_why_title" maxlength="120"
                                   value="<?= $oldAttr('home_why_title') ?>" class="form-control<?= invalid_class('home_why_title') ?>">
                            <?= field_error('home_why_title') ?>
                        </div>
                        <div class="col-12">
                            <label for="field-home_why_subtitle" class="form-label fw-medium">Subtitle</label>
                            <input type="text" id="field-home_why_subtitle" name="home_why_subtitle" maxlength="250"
                                   value="<?= $oldAttr('home_why_subtitle') ?>" class="form-control<?= invalid_class('home_why_subtitle') ?>">
                            <?= field_error('home_why_subtitle') ?>
                        </div>
                    </div>

                    <div class="row g-3">
                        <?php for ($i = 1; $i <= 4; $i++): ?>
                            <div class="col-md-6">
                                <div class="p-3 bg-light border rounded h-100">
                                    <label for="field-home_why_<?= $i ?>_title" class="form-label fw-medium">Feature card <?= $i ?> title</label>
                                    <input type="text" id="field-home_why_<?= $i ?>_title" name="home_why_<?= $i ?>_title" maxlength="80"
                                           value="<?= $oldAttr('home_why_' . $i . '_title') ?>" class="form-control mb-2<?= invalid_class('home_why_' . $i . '_title') ?>">
                                    <?= field_error('home_why_' . $i . '_title') ?>

                                    <label for="field-home_why_<?= $i ?>_text" class="form-label small text-muted-ink">Description</label>
                                    <textarea id="field-home_why_<?= $i ?>_text" name="home_why_<?= $i ?>_text" rows="2" maxlength="220"
                                              class="form-control form-control-sm<?= invalid_class('home_why_' . $i . '_text') ?>"><?= esc($oldVal('home_why_' . $i . '_text')) ?></textarea>
                                    <?= field_error('home_why_' . $i . '_text') ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </section>

            <!-- How It Works -->
            <section id="home-how" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-list-ol me-2 text-primary" aria-hidden="true"></i>How it works</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_show_how" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_show_how" name="home_show_how" value="1"<?= $isOn('home_show_how') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_show_how">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="field-home_how_eyebrow" class="form-label fw-medium">Eyebrow</label>
                            <input type="text" id="field-home_how_eyebrow" name="home_how_eyebrow" maxlength="60"
                                   value="<?= $oldAttr('home_how_eyebrow') ?>" class="form-control<?= invalid_class('home_how_eyebrow') ?>">
                            <?= field_error('home_how_eyebrow') ?>
                        </div>
                        <div class="col-md-8">
                            <label for="field-home_how_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-home_how_title" name="home_how_title" maxlength="120"
                                   value="<?= $oldAttr('home_how_title') ?>" class="form-control<?= invalid_class('home_how_title') ?>">
                            <?= field_error('home_how_title') ?>
                        </div>
                    </div>

                    <div class="row g-3">
                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <div class="col-md-4">
                                <div class="p-3 bg-light border rounded h-100">
                                    <label for="field-home_how_<?= $i ?>_title" class="form-label fw-medium">Step <?= $i ?> title</label>
                                    <input type="text" id="field-home_how_<?= $i ?>_title" name="home_how_<?= $i ?>_title" maxlength="80"
                                           value="<?= $oldAttr('home_how_' . $i . '_title') ?>" class="form-control mb-2<?= invalid_class('home_how_' . $i . '_title') ?>">
                                    <?= field_error('home_how_' . $i . '_title') ?>

                                    <label for="field-home_how_<?= $i ?>_text" class="form-label small text-muted-ink">Description</label>
                                    <textarea id="field-home_how_<?= $i ?>_text" name="home_how_<?= $i ?>_text" rows="2" maxlength="220"
                                              class="form-control form-control-sm<?= invalid_class('home_how_' . $i . '_text') ?>"><?= esc($oldVal('home_how_' . $i . '_text')) ?></textarea>
                                    <?= field_error('home_how_' . $i . '_text') ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </section>

            <!-- Bottom CTA Banner -->
            <section id="home-cta" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-megaphone me-2 text-primary" aria-hidden="true"></i>Bottom call-to-action banner</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_show_cta" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_show_cta" name="home_show_cta" value="1"<?= $isOn('home_show_cta') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_show_cta">Show section</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="field-home_cta_title" class="form-label fw-medium">Heading</label>
                            <input type="text" id="field-home_cta_title" name="home_cta_title" maxlength="120"
                                   value="<?= $oldAttr('home_cta_title') ?>" class="form-control<?= invalid_class('home_cta_title') ?>">
                            <?= field_error('home_cta_title') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-home_cta_text" class="form-label fw-medium">Subtitle</label>
                            <input type="text" id="field-home_cta_text" name="home_cta_text" maxlength="250"
                                   value="<?= $oldAttr('home_cta_text') ?>" class="form-control<?= invalid_class('home_cta_text') ?>">
                            <?= field_error('home_cta_text') ?>
                        </div>
                        <div class="col-md-5">
                            <label for="field-home_cta_button_label" class="form-label fw-medium">Primary button label</label>
                            <input type="text" id="field-home_cta_button_label" name="home_cta_button_label" maxlength="50"
                                   value="<?= $oldAttr('home_cta_button_label') ?>" class="form-control<?= invalid_class('home_cta_button_label') ?>">
                            <?= field_error('home_cta_button_label') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-home_cta_button_url" class="form-label fw-medium">Primary button link</label>
                            <input type="text" id="field-home_cta_button_url" name="home_cta_button_url" maxlength="255" placeholder="/courses"
                                   value="<?= $oldAttr('home_cta_button_url') ?>" class="form-control<?= invalid_class('home_cta_button_url') ?>">
                            <?= field_error('home_cta_button_url') ?>
                        </div>
                        <div class="col-md-5">
                            <label for="field-home_cta_secondary_label" class="form-label fw-medium">Secondary button label <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-home_cta_secondary_label" name="home_cta_secondary_label" maxlength="50"
                                   value="<?= $oldAttr('home_cta_secondary_label') ?>" class="form-control<?= invalid_class('home_cta_secondary_label') ?>">
                            <?= field_error('home_cta_secondary_label') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-home_cta_secondary_url" class="form-label fw-medium">Secondary button link <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-home_cta_secondary_url" name="home_cta_secondary_url" maxlength="255" placeholder="Leave blank for student registration"
                                   value="<?= $oldAttr('home_cta_secondary_url') ?>" class="form-control<?= invalid_class('home_cta_secondary_url') ?>">
                            <div class="form-text">Leave blank to link to student registration (when enabled), or enter a custom path / URL.</div>
                            <?= field_error('home_cta_secondary_url') ?>
                        </div>
                    </div>
                </div>
            </section>

            <section class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-chat-quote me-2 text-primary" aria-hidden="true"></i>Testimonials section</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="home_show_testimonials" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-home_show_testimonials" name="home_show_testimonials" value="1"<?= $isOn('home_show_testimonials') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-home_show_testimonials">Show on homepage</label>
                    </div>
                </div>
                <div class="pankh-card__body small text-secondary-ink">
                    Toggle off to hide the before-footer testimonials section on the homepage.
                </div>
            </section>

            <div class="d-flex justify-content-end mb-4">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save homepage
                </button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    function heroTrustHighlights(initial, max) {
        let seq = 0;
        const items = (Array.isArray(initial) ? initial : []).map((item) => ({
            key: ++seq,
            label: item.label || '',
            value: item.value || '',
            labelError: item.labelError || '',
            valueError: item.valueError || '',
        }));

        if (items.length === 0) {
            items.push({ key: ++seq, label: '', value: '', labelError: '', valueError: '' });
        }

        return {
            max: max || 8,
            seq,
            items,
            get emptySlots() {
                const slots = [];
                for (let slot = this.items.length + 1; slot <= this.max; slot++) {
                    slots.push(slot);
                }
                return slots;
            },
            add() {
                if (this.items.length >= this.max) {
                    return;
                }
                this.items.push({ key: ++this.seq, label: '', value: '', labelError: '', valueError: '' });
            },
            remove(index) {
                if (this.items.length === 1) {
                    this.items[0].label = '';
                    this.items[0].value = '';
                    this.items[0].labelError = '';
                    this.items[0].valueError = '';
                    return;
                }
                this.items.splice(index, 1);
            },
        };
    }
</script>
<?= $this->endSection() ?>
