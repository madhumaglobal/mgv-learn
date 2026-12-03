<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, string|null> $values
 */
$oldVal  = static fn (string $key, string $fallback = ''): string => (string) old($key, $values[$key] ?? $fallback, false);
$oldAttr = static fn (string $key, string $fallback = ''): string => esc($oldVal($key, $fallback), 'attr');
$isOn    = static fn (string $key, string $fallback = '1'): bool => $oldVal($key, $fallback) === '1';

$viewBtn = '<a href="' . url_to('web.contact') . '" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm">'
    . '<i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>View contact page</a>';
?>
<nav aria-label="Breadcrumb" class="mb-2">
    <a href="<?= url_to('admin.pages') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All pages</a>
</nav>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $viewBtn], ['saveData' => false]) ?>

<div class="row g-4">
    <div class="col-xl-10">
        <form method="post" action="<?= url_to('admin.pages.contact.update') ?>" novalidate>
            <?= csrf_field() ?>

            <!-- Header & Form -->
            <section class="pankh-card mb-4">
                <div class="pankh-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-envelope me-2 text-primary" aria-hidden="true"></i>Header &amp; contact form</h2>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="field-contact_hero_title" class="form-label fw-medium">Page heading</label>
                            <input type="text" id="field-contact_hero_title" name="contact_hero_title" maxlength="120"
                                   value="<?= $oldAttr('contact_hero_title') ?>" class="form-control<?= invalid_class('contact_hero_title') ?>">
                            <?= field_error('contact_hero_title') ?>
                        </div>

                        <div class="col-md-7">
                            <label for="field-contact_hero_subtitle" class="form-label fw-medium">Page subtitle</label>
                            <input type="text" id="field-contact_hero_subtitle" name="contact_hero_subtitle" maxlength="250"
                                   value="<?= $oldAttr('contact_hero_subtitle') ?>" class="form-control<?= invalid_class('contact_hero_subtitle') ?>">
                            <?= field_error('contact_hero_subtitle') ?>
                        </div>

                        <div class="col-md-5">
                            <label for="field-contact_submit_label" class="form-label fw-medium">Submit button label</label>
                            <input type="text" id="field-contact_submit_label" name="contact_submit_label" maxlength="50"
                                   value="<?= $oldAttr('contact_submit_label') ?>" class="form-control<?= invalid_class('contact_submit_label') ?>">
                            <?= field_error('contact_submit_label') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Sidebar Info & Tips -->
            <section class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-layout-sidebar-reverse me-2 text-primary" aria-hidden="true"></i>Sidebar info &amp; tips</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="contact_show_sidebar" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-contact_show_sidebar" name="contact_show_sidebar" value="1"<?= $isOn('contact_show_sidebar') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-contact_show_sidebar">Show sidebar</label>
                    </div>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="field-contact_sidebar_title" class="form-label fw-medium">Sidebar heading</label>
                            <input type="text" id="field-contact_sidebar_title" name="contact_sidebar_title" maxlength="100"
                                   value="<?= $oldAttr('contact_sidebar_title') ?>" class="form-control<?= invalid_class('contact_sidebar_title') ?>">
                            <?= field_error('contact_sidebar_title') ?>
                        </div>

                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <div class="col-12">
                                <label for="field-contact_tip_<?= $i ?>" class="form-label fw-medium">Tip <?= $i ?> <span class="text-muted-ink fw-normal">(leave blank to hide)</span></label>
                                <input type="text" id="field-contact_tip_<?= $i ?>" name="contact_tip_<?= $i ?>" maxlength="250"
                                       value="<?= $oldAttr('contact_tip_' . $i) ?>" class="form-control<?= invalid_class('contact_tip_' . $i) ?>">
                                <?= field_error('contact_tip_' . $i) ?>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <hr class="my-4">
                    <h3 class="h6 fw-semibold mb-3">Direct contact details</h3>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="field-contact_email_prefix" class="form-label fw-medium">Email intro text</label>
                            <input type="text" id="field-contact_email_prefix" name="contact_email_prefix" maxlength="80"
                                   value="<?= $oldAttr('contact_email_prefix') ?>" class="form-control<?= invalid_class('contact_email_prefix') ?>">
                            <?= field_error('contact_email_prefix') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-support_email" class="form-label fw-medium">Contact email</label>
                            <input type="email" id="field-support_email" name="support_email" maxlength="191"
                                   value="<?= $oldAttr('support_email') ?>" class="form-control<?= invalid_class('support_email') ?>">
                            <div class="form-text">Synced with Settings → General. Leave blank to hide email on the Contact page.</div>
                            <?= field_error('support_email') ?>
                        </div>

                        <div class="col-md-5">
                            <label for="field-contact_phone_label" class="form-label fw-medium">Phone label</label>
                            <input type="text" id="field-contact_phone_label" name="contact_phone_label" maxlength="40"
                                   value="<?= $oldAttr('contact_phone_label') ?>" class="form-control<?= invalid_class('contact_phone_label') ?>">
                            <?= field_error('contact_phone_label') ?>
                        </div>
                        <div class="col-md-7">
                            <label for="field-contact_phone" class="form-label fw-medium">Contact phone <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="tel" id="field-contact_phone" name="contact_phone" maxlength="30" placeholder="+91 98765 43210"
                                   value="<?= $oldAttr('contact_phone') ?>" class="form-control<?= invalid_class('contact_phone') ?>">
                            <div class="form-text">Synced with Settings → General. Shown on the Contact page and footer when set.</div>
                            <?= field_error('contact_phone') ?>
                        </div>
                    </div>
                </div>
            </section>

            <section class="pankh-card mb-4">
                <div class="pankh-card__header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-chat-quote me-2 text-primary" aria-hidden="true"></i>Testimonials section</h2>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="contact_show_testimonials" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="field-contact_show_testimonials" name="contact_show_testimonials" value="1"<?= $isOn('contact_show_testimonials') ? ' checked' : '' ?>>
                        <label class="form-check-label small fw-medium" for="field-contact_show_testimonials">Show on Contact page</label>
                    </div>
                </div>
                <div class="pankh-card__body small text-secondary-ink">
                    Toggle off to hide the before-footer testimonials section on the Contact page.
                </div>
            </section>

            <div class="d-flex justify-content-end mb-4">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save contact page
                </button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
