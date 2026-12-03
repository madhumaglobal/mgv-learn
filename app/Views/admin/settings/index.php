<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<?php
/**
 * @var array<string, string|null> $values
 * @var string                     $gatewayLabel
 * @var array<string, mixed>       $gatewayState
 * @var string                     $webhookUrl
 * @var list<string>               $webhookEvents
 * @var array<string, bool>        $envLocked
 * @var array<string, bool>        $dbSecrets
 * @var bool                       $canEncrypt
 * @var string|null                $logoUrl
 * @var string|null                $faviconUrl
 * @var int                        $logoMaxKb
 * @var int                        $faviconMaxKb
 */
$oldVal = static fn (string $key, string $fallback = ''): string => (string) old($key, $values[$key] ?? $fallback, false);
$oldAttr = static fn (string $key, string $fallback = ''): string => esc($oldVal($key, $fallback), 'attr');

$studentLoginOn    = $oldVal('student_login_enabled', '1') === '1';
$registrationOn    = $oldVal('registration_enabled', '1') === '1';
$captureAuthOn     = $oldVal('razorpay_capture_authorized', '1') === '1';
$primaryColor      = $oldVal('brand_color', \App\Services\SettingsService::DEFAULT_BRAND_COLOR);
$secondaryColor    = $oldVal('secondary_color', \App\Services\SettingsService::DEFAULT_SECONDARY_COLOR);
$taxDisplay        = $oldVal('tax_display', \App\Services\SettingsService::TAX_DISPLAY_NONE);
$checkoutMode      = $oldVal('checkout_mode', \App\Services\SettingsService::CHECKOUT_MODE_GATEWAY);
$headerCtaOn       = $oldVal('header_cta_enabled', '0') === '1';
$topStripOn        = $oldVal('top_strip_enabled', '0') === '1';
$topStripFixed     = $oldVal('top_strip_fixed', '1') === '1';
$headerCtaNewTab   = $oldVal('header_cta_new_tab', '0') === '1';
$courseAccess      = $oldVal('default_course_access', 'free');
$enrollmentStatus  = $oldVal('default_enrollment_status', 'active');
$razorpayMode      = $oldVal('razorpay_mode', 'test');
?>

<div class="row g-4">
    <div class="col-xl-9">
        <nav aria-label="Settings sections" class="d-flex flex-wrap gap-2 mb-3">
            <a href="#settings-general" class="btn btn-sm btn-outline-secondary">General</a>
            <a href="#settings-branding" class="btn btn-sm btn-outline-secondary">Branding</a>
            <a href="#settings-social" class="btn btn-sm btn-outline-secondary">Social media</a>
            <a href="#settings-commerce" class="btn btn-sm btn-outline-secondary">Commerce</a>
            <a href="#settings-learning" class="btn btn-sm btn-outline-secondary">Learning</a>
            <a href="<?= url_to('admin.email') ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-envelope-at me-1" aria-hidden="true"></i>Email settings</a>
        </nav>

        <form method="post" action="<?= url_to('admin.settings.update') ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <!-- General -->
            <section id="settings-general" class="pankh-card mb-4">
                <div class="pankh-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-sliders me-2 text-primary" aria-hidden="true"></i>General</h2>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="field-site_name" class="form-label fw-medium">Website name</label>
                            <input type="text" id="field-site_name" name="site_name" maxlength="100" required
                                   value="<?= $oldAttr('site_name') ?>" class="form-control<?= invalid_class('site_name') ?>">
                            <?= field_error('site_name') ?>
                        </div>

                        <div class="col-12">
                            <div class="p-3 bg-light border rounded">
                                <input type="hidden" name="top_strip_enabled" value="0">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="field-top_strip_enabled"
                                           name="top_strip_enabled" value="1"<?= $topStripOn ? ' checked' : '' ?>>
                                    <label class="form-check-label fw-medium" for="field-top_strip_enabled">Show a text strip at the top of public pages</label>
                                </div>
                                <label for="field-top_strip_text" class="form-label fw-medium">Strip text</label>
                                <input type="text" id="field-top_strip_text" name="top_strip_text" maxlength="180"
                                       placeholder="Admissions open for the new batch"
                                       value="<?= $oldAttr('top_strip_text') ?>" class="form-control<?= invalid_class('top_strip_text') ?>">
                                <div class="form-text">One line, shown above the menu. A web address or an HTML link stays white so it shows on the strip. Turn the switch off to hide it.</div>
                                <?= field_error('top_strip_text') ?>
                                <input type="hidden" name="top_strip_fixed" value="0">
                                <div class="form-check form-switch mt-3 mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="field-top_strip_fixed"
                                           name="top_strip_fixed" value="1"<?= $topStripFixed ? ' checked' : '' ?>>
                                    <label class="form-check-label fw-medium" for="field-top_strip_fixed">Keep the strip fixed while scrolling</label>
                                </div>
                                <div class="form-text">When this is off, the strip scrolls away and only the menu stays at the top.</div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="field-site_tagline" class="form-label fw-medium">Website tagline</label>
                            <input type="text" id="field-site_tagline" name="site_tagline" maxlength="150"
                                   value="<?= $oldAttr('site_tagline') ?>" class="form-control<?= invalid_class('site_tagline') ?>">
                            <?= field_error('site_tagline') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-site_url" class="form-label fw-medium">Website URL <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="url" id="field-site_url" name="site_url" maxlength="255" placeholder="<?= esc(rtrim(base_url(), '/'), 'attr') ?>"
                                   value="<?= $oldAttr('site_url') ?>" class="form-control<?= invalid_class('site_url') ?>">
                            <div class="form-text">Public URL of this installation. Leave blank to use the default application URL.</div>
                            <?= field_error('site_url') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-support_email" class="form-label fw-medium">Contact email</label>
                            <input type="email" id="field-support_email" name="support_email" maxlength="191"
                                   value="<?= $oldAttr('support_email') ?>" class="form-control<?= invalid_class('support_email') ?>">
                            <div class="form-text">Receives contact form messages and is shown on the Contact page.</div>
                            <?= field_error('support_email') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-contact_phone" class="form-label fw-medium">Contact phone <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="tel" id="field-contact_phone" name="contact_phone" maxlength="30" placeholder="+91 98765 43210"
                                   value="<?= $oldAttr('contact_phone') ?>" class="form-control<?= invalid_class('contact_phone') ?>">
                            <div class="form-text">Shown on the Contact page and site footer when set.</div>
                            <?= field_error('contact_phone') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-whatsapp_number" class="form-label fw-medium">WhatsApp number <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="tel" id="field-whatsapp_number" name="whatsapp_number" maxlength="30" placeholder="+91 98765 43210"
                                   value="<?= $oldAttr('whatsapp_number') ?>" class="form-control<?= invalid_class('whatsapp_number') ?>">
                            <div class="form-text">Include the country code. A WhatsApp chat button appears at the bottom right of public pages only when this is set.</div>
                            <?= field_error('whatsapp_number') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-whatsapp_message" class="form-label fw-medium">WhatsApp greeting message <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-whatsapp_message" name="whatsapp_message" maxlength="300" placeholder="Hi, I have a question about your courses."
                                   value="<?= $oldAttr('whatsapp_message') ?>" class="form-control<?= invalid_class('whatsapp_message') ?>">
                            <div class="form-text">Prefilled in the chat when a visitor clicks the button.</div>
                            <?= field_error('whatsapp_message') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-site_favicon" class="form-label fw-medium">Favicon <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <?php if ($faviconUrl !== null): ?>
                                <div class="d-flex align-items-center gap-3 mb-2 p-2 border rounded bg-light">
                                    <img src="<?= esc($faviconUrl, 'attr') ?>" alt="Current favicon" class="pankh-settings-preview--favicon rounded">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" id="field-remove_site_favicon" name="remove_site_favicon" value="1">
                                        <label class="form-check-label small" for="field-remove_site_favicon">Remove current favicon</label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <input type="file" id="field-site_favicon" name="site_favicon" accept="image/png,image/jpeg,image/webp"
                                   class="form-control<?= invalid_class('site_favicon') ?>">
                            <div class="form-text">Square PNG, JPG, or WebP up to <?= esc(\App\Libraries\UploadStorage::formatKb($faviconMaxKb)) ?>. Resized to 64×64 PNG automatically.</div>
                            <?= field_error('site_favicon') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Branding -->
            <section id="settings-branding" class="pankh-card mb-4">
                <div class="pankh-card__header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-palette me-2 text-primary" aria-hidden="true"></i>Branding &amp; public pages</h2>
                    <a href="<?= url_to('admin.homepage') ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-house-gear me-1" aria-hidden="true"></i>Edit all homepage sections</a>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="field-brand_color" class="form-label fw-medium">Primary color</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" id="field-brand_color" name="brand_color"
                                       value="<?= esc($primaryColor !== '' ? $primaryColor : \App\Services\SettingsService::DEFAULT_BRAND_COLOR, 'attr') ?>"
                                       class="form-control form-control-color<?= invalid_class('brand_color') ?>" title="Choose the primary color">
                                <span class="small text-muted-ink">Buttons, links, and highlights.</span>
                            </div>
                            <?= field_error('brand_color') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-secondary_color" class="form-label fw-medium">Secondary color</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" id="field-secondary_color" name="secondary_color"
                                       value="<?= esc($secondaryColor !== '' ? $secondaryColor : \App\Services\SettingsService::DEFAULT_SECONDARY_COLOR, 'attr') ?>"
                                       class="form-control form-control-color<?= invalid_class('secondary_color') ?>" title="Choose the secondary color">
                                <span class="small text-muted-ink">Secondary accents and admin sidebar.</span>
                            </div>
                            <?= field_error('secondary_color') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-site_logo" class="form-label fw-medium">Website logo <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <?php if ($logoUrl !== null): ?>
                                <div class="d-flex flex-wrap align-items-center gap-3 mb-2 p-2 border rounded bg-light">
                                    <img src="<?= esc($logoUrl, 'attr') ?>" alt="Current website logo" class="pankh-settings-preview">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" id="field-remove_site_logo" name="remove_site_logo" value="1">
                                        <label class="form-check-label small" for="field-remove_site_logo">Remove current logo</label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <input type="file" id="field-site_logo" name="site_logo" accept="image/png,image/jpeg,image/webp"
                                   class="form-control<?= invalid_class('site_logo') ?>">
                            <div class="form-text">PNG, JPG, or WebP up to <?= esc(\App\Libraries\UploadStorage::formatKb($logoMaxKb)) ?>. Shown in the navbar, footer, and sidebars; defaults to the built-in emblem when empty.</div>
                            <?= field_error('site_logo') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-footer_text" class="form-label fw-medium">Footer text <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-footer_text" name="footer_text" maxlength="300"
                                   placeholder="© <?= esc(date('Y'), 'attr') ?> <?= esc($appName, 'attr') ?>"
                                   value="<?= $oldAttr('footer_text') ?>" class="form-control<?= invalid_class('footer_text') ?>">
                            <div class="form-text">Plain text shown in the bottom bar of the public footer. Leave empty for the default copyright line.</div>
                            <?= field_error('footer_text') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-hero_title" class="form-label fw-medium">Homepage headline <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-hero_title" name="hero_title" maxlength="120"
                                   value="<?= $oldAttr('hero_title') ?>" class="form-control<?= invalid_class('hero_title') ?>">
                            <div class="form-text">Leave empty to use the website tagline.</div>
                            <?= field_error('hero_title') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-hero_subtitle" class="form-label fw-medium">Homepage introduction</label>
                            <textarea id="field-hero_subtitle" name="hero_subtitle" rows="4"
                                      class="form-control<?= invalid_class('hero_subtitle') ?>"><?= esc($oldVal('hero_subtitle')) ?></textarea>
                            <?= field_error('hero_subtitle') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-about_content" class="form-label fw-medium">About page text</label>
                            <textarea id="field-about_content" name="about_content" rows="5" maxlength="5000"
                                      class="form-control<?= invalid_class('about_content') ?>"><?= esc($oldVal('about_content')) ?></textarea>
                            <div class="form-text">Plain text. Leave a blank line between paragraphs.</div>
                            <?= field_error('about_content') ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Social media -->
            <section id="settings-social" class="pankh-card mb-4">
                <div class="pankh-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-share me-2 text-primary" aria-hidden="true"></i>Social media</h2>
                </div>
                <div class="pankh-card__body">
                    <p class="small text-secondary-ink">Paste the full address of each profile. Icons appear in the website footer for the profiles you fill in; empty fields are not shown. WhatsApp uses the WhatsApp number under General.</p>
                    <div class="row g-3">
                        <?php foreach (\App\Services\SettingsService::SOCIAL_NETWORKS as $network => [$networkLabel, $networkIcon, $networkExample]): ?>
                            <div class="col-md-6">
                                <label for="field-social_<?= esc($network, 'attr') ?>" class="form-label fw-medium">
                                    <i class="bi <?= esc($networkIcon, 'attr') ?> me-1" aria-hidden="true"></i><?= esc($networkLabel) ?>
                                </label>
                                <input type="url" id="field-social_<?= esc($network, 'attr') ?>" name="social_<?= esc($network, 'attr') ?>" maxlength="255"
                                       placeholder="<?= esc($networkExample, 'attr') ?>" autocomplete="off"
                                       value="<?= $oldAttr('social_' . $network) ?>" class="form-control<?= invalid_class('social_' . $network) ?>">
                                <?= field_error('social_' . $network) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>

            <!-- Commerce -->
            <section id="settings-commerce" class="pankh-card mb-4" x-data="{ checkoutMode: '<?= esc($checkoutMode, 'js') ?>', headerCta: <?= $headerCtaOn ? 'true' : 'false' ?> }">
                <div class="pankh-card__header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-credit-card me-2 text-primary" aria-hidden="true"></i>Commerce</h2>
                    <span class="badge rounded-pill text-bg-info fw-medium" x-show="checkoutMode === 'external_link'"<?= $checkoutMode !== 'external_link' ? ' x-cloak' : '' ?>><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>External / affiliate links</span>
                    <span x-show="checkoutMode !== 'external_link'"<?= $checkoutMode === 'external_link' ? ' x-cloak' : '' ?>>
                        <?php if ($gatewayState['configured']): ?>
                            <span class="badge rounded-pill text-bg-success fw-medium"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= esc($gatewayLabel) ?> enabled (<?= esc(ucfirst((string) $gatewayState['mode'])) ?>)</span>
                        <?php else: ?>
                            <span class="badge rounded-pill text-bg-secondary fw-medium"><?= esc($gatewayLabel) ?> not configured</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="field-checkout_mode" class="form-label fw-medium">Course selling mode</label>
                            <select id="field-checkout_mode" name="checkout_mode" x-model="checkoutMode" class="form-select<?= invalid_class('checkout_mode') ?>">
                                <?php foreach (\App\Services\SettingsService::CHECKOUT_MODE_OPTIONS as $option => $label): ?>
                                    <option value="<?= esc($option, 'attr') ?>"<?= $checkoutMode === $option ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Choose whether paid courses use the built-in payment gateway, external payment / affiliate links, or both per course.</div>
                            <?= field_error('checkout_mode') ?>
                        </div>

                        <div class="col-12" x-show="checkoutMode !== 'gateway'"<?= $checkoutMode === 'gateway' ? ' x-cloak' : '' ?>>
                            <div class="p-3 bg-light border rounded">
                                <input type="hidden" name="header_cta_enabled" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="field-header_cta_enabled"
                                           name="header_cta_enabled" value="1" x-model="headerCta"<?= $headerCtaOn ? ' checked' : '' ?>>
                                    <label class="form-check-label fw-medium" for="field-header_cta_enabled">Show a call-to-action button on the right side of the header</label>
                                </div>
                                <div class="form-text">Useful when selling external/affiliate courses without student login.</div>

                                <div class="row g-3 mt-1" x-show="headerCta"<?= ! $headerCtaOn ? ' x-cloak' : '' ?>>
                                    <div class="col-md-5">
                                        <label for="field-header_cta_label" class="form-label fw-medium">Button label</label>
                                        <input type="text" id="field-header_cta_label" name="header_cta_label" maxlength="40"
                                               placeholder="Browse courses"
                                               value="<?= $oldAttr('header_cta_label') ?>" class="form-control<?= invalid_class('header_cta_label') ?>">
                                        <?= field_error('header_cta_label') ?>
                                    </div>
                                    <div class="col-md-7">
                                        <label for="field-header_cta_url" class="form-label fw-medium">Button link</label>
                                        <input type="text" id="field-header_cta_url" name="header_cta_url" maxlength="255"
                                               placeholder="/courses or https://example.com"
                                               value="<?= $oldAttr('header_cta_url') ?>" class="form-control<?= invalid_class('header_cta_url') ?>">
                                        <div class="form-text">Use an internal path such as <code>/courses</code> or <code>/contact</code>, or a full <code>https://</code> link.</div>
                                        <?= field_error('header_cta_url') ?>
                                    </div>
                                    <div class="col-12">
                                        <input type="hidden" name="header_cta_new_tab" value="0">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" id="field-header_cta_new_tab"
                                                   name="header_cta_new_tab" value="1"<?= $headerCtaNewTab ? ' checked' : '' ?>>
                                            <label class="form-check-label small fw-medium" for="field-header_cta_new_tab">Open link in a new tab</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label for="field-default_currency" class="form-label fw-medium">Currency</label>
                            <input type="text" id="field-default_currency" name="default_currency" maxlength="3" required
                                   value="<?= $oldAttr('default_currency') ?>" class="form-control text-uppercase<?= invalid_class('default_currency') ?>">
                            <div class="form-text">3-letter ISO code, e.g. USD, INR, EUR.</div>
                            <?= field_error('default_currency') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="field-currency_symbol" class="form-label fw-medium">Currency symbol <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-currency_symbol" name="currency_symbol" maxlength="10" placeholder="$, ₹, €"
                                   value="<?= $oldAttr('currency_symbol') ?>" class="form-control<?= invalid_class('currency_symbol') ?>">
                            <div class="form-text">Overrides the default symbol for the site currency.</div>
                            <?= field_error('currency_symbol') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="field-tax_display" class="form-label fw-medium">Tax display</label>
                            <select id="field-tax_display" name="tax_display" class="form-select<?= invalid_class('tax_display') ?>">
                                <?php foreach (\App\Services\SettingsService::TAX_DISPLAY_OPTIONS as $option => $label): ?>
                                    <option value="<?= esc($option, 'attr') ?>"<?= $taxDisplay === $option ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Display note only; no tax is calculated.</div>
                            <?= field_error('tax_display') ?>
                        </div>
                    </div>

                    <div x-show="checkoutMode !== 'external_link'"<?= $checkoutMode === 'external_link' ? ' x-cloak' : '' ?>>
                    <hr class="my-4">

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h3 class="h6 fw-semibold mb-0">Payment gateway configuration</h3>
                            <p class="small text-muted-ink mb-0">Secrets are encrypted at rest and never displayed after saving. Environment variables in <code>.env</code> always take precedence.</p>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="field-payment_gateway" class="form-label fw-medium">Gateway</label>
                            <select id="field-payment_gateway" name="payment_gateway" class="form-select<?= invalid_class('payment_gateway') ?>">
                                <option value="razorpay"<?= $oldVal('payment_gateway', 'razorpay') === 'razorpay' ? ' selected' : '' ?>>Razorpay</option>
                            </select>
                            <?= field_error('payment_gateway') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-razorpay_mode" class="form-label fw-medium">
                                Razorpay mode
                                <?php if ($envLocked['razorpay_mode']): ?>
                                    <span class="badge text-bg-light border text-secondary ms-1">Set in .env</span>
                                <?php endif; ?>
                            </label>
                            <?php $displayedMode = $envLocked['razorpay_mode'] ? (string) $gatewayState['mode'] : $razorpayMode; ?>
                            <select id="field-razorpay_mode" name="razorpay_mode" class="form-select<?= invalid_class('razorpay_mode') ?>"<?= $envLocked['razorpay_mode'] ? ' disabled' : '' ?>>
                                <option value="test"<?= $displayedMode === 'test' ? ' selected' : '' ?>>Test</option>
                                <option value="live"<?= $displayedMode === 'live' ? ' selected' : '' ?>>Live</option>
                            </select>
                            <div class="form-text">Must match the Key ID prefix (<code>rzp_test_</code> or <code>rzp_live_</code>). Live mode requires HTTPS.</div>
                            <?= field_error('razorpay_mode') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-razorpay_key_id" class="form-label fw-medium">
                                Razorpay Key ID (public)
                                <?php if ($envLocked['razorpay_key_id']): ?>
                                    <span class="badge text-bg-light border text-secondary ms-1">Set in .env</span>
                                <?php endif; ?>
                            </label>
                            <input type="text" id="field-razorpay_key_id" name="razorpay_key_id" maxlength="100" autocomplete="off" spellcheck="false"
                                   placeholder="rzp_test_xxxxxxxxxxxxxx"
                                   value="<?= $envLocked['razorpay_key_id'] ? esc((string) ($gatewayState['public_key'] ?? ''), 'attr') : $oldAttr('razorpay_key_id') ?>"
                                   class="form-control font-monospace<?= invalid_class('razorpay_key_id') ?>"<?= $envLocked['razorpay_key_id'] ? ' disabled' : '' ?>>
                            <div class="form-text">Public key passed to Razorpay Checkout in the browser.</div>
                            <?= field_error('razorpay_key_id') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-razorpay_key_secret" class="form-label fw-medium">
                                Razorpay Key Secret
                                <?php if ($envLocked['razorpay_key_secret']): ?>
                                    <span class="badge text-bg-light border text-secondary ms-1">Set in .env</span>
                                <?php elseif ($dbSecrets['key_secret']): ?>
                                    <span class="badge text-bg-success-subtle text-success border border-success-subtle ms-1">Stored (encrypted)</span>
                                <?php endif; ?>
                            </label>
                            <input type="password" id="field-razorpay_key_secret" name="razorpay_key_secret" maxlength="200" autocomplete="new-password"
                                   placeholder="<?= $envLocked['razorpay_key_secret'] ? 'Configured in .env' : ($dbSecrets['key_secret'] ? 'Leave blank to keep stored secret' : 'Enter key secret') ?>"
                                   class="form-control font-monospace<?= invalid_class('razorpay_key_secret') ?>"<?= $envLocked['razorpay_key_secret'] ? ' disabled' : '' ?>>
                            <?php if ($dbSecrets['key_secret'] && ! $envLocked['razorpay_key_secret']): ?>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" id="field-clear_razorpay_key_secret" name="clear_razorpay_key_secret" value="1">
                                    <label class="form-check-label small text-muted-ink" for="field-clear_razorpay_key_secret">Clear stored key secret</label>
                                </div>
                            <?php endif; ?>
                            <?= field_error('razorpay_key_secret') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-razorpay_webhook_secret" class="form-label fw-medium">
                                Razorpay Webhook Secret
                                <?php if ($envLocked['razorpay_webhook_secret']): ?>
                                    <span class="badge text-bg-light border text-secondary ms-1">Set in .env</span>
                                <?php elseif ($dbSecrets['webhook_secret']): ?>
                                    <span class="badge text-bg-success-subtle text-success border border-success-subtle ms-1">Stored (encrypted)</span>
                                <?php endif; ?>
                            </label>
                            <input type="password" id="field-razorpay_webhook_secret" name="razorpay_webhook_secret" maxlength="200" autocomplete="new-password"
                                   placeholder="<?= $envLocked['razorpay_webhook_secret'] ? 'Configured in .env' : ($dbSecrets['webhook_secret'] ? 'Leave blank to keep stored secret' : 'Enter webhook secret') ?>"
                                   class="form-control font-monospace<?= invalid_class('razorpay_webhook_secret') ?>"<?= $envLocked['razorpay_webhook_secret'] ? ' disabled' : '' ?>>
                            <?php if ($dbSecrets['webhook_secret'] && ! $envLocked['razorpay_webhook_secret']): ?>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" id="field-clear_razorpay_webhook_secret" name="clear_razorpay_webhook_secret" value="1">
                                    <label class="form-check-label small text-muted-ink" for="field-clear_razorpay_webhook_secret">Clear stored webhook secret</label>
                                </div>
                            <?php endif; ?>
                            <?= field_error('razorpay_webhook_secret') ?>
                        </div>

                        <?php if (! $canEncrypt): ?>
                            <div class="col-12">
                                <div class="alert alert-warning small mb-0" role="status">
                                    <code>encryption.key</code> is not set in <code>.env</code>. Set it before saving gateway secrets in the database, or configure Razorpay credentials directly in <code>.env</code>.
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="col-12">
                            <input type="hidden" name="razorpay_capture_authorized" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="field-razorpay_capture_authorized"
                                       name="razorpay_capture_authorized" value="1"<?= $captureAuthOn ? ' checked' : '' ?>>
                                <label class="form-check-label fw-medium" for="field-razorpay_capture_authorized">Automatically capture verified authorized payments</label>
                            </div>
                            <div class="form-text">Captures verified payments server-side for the exact order amount when manual capture is enabled on Razorpay.</div>
                        </div>

                        <div class="col-12">
                            <div class="p-3 bg-light border rounded small">
                                <div class="mb-1"><strong>Webhook URL:</strong> <code class="text-break user-select-all"><?= esc($webhookUrl) ?></code></div>
                                <div><strong>Events:</strong> <?= esc(implode(', ', $webhookEvents)) ?></div>
                                <?php if ($gatewayState['issues'] !== []): ?>
                                    <ul class="text-danger mt-2 mb-0 ps-3">
                                        <?php foreach ($gatewayState['issues'] as $issue): ?>
                                            <li><?= esc($issue) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
            </section>

            <!-- Learning -->
            <section id="settings-learning" class="pankh-card mb-4" x-data="{ studentLogin: <?= $studentLoginOn ? 'true' : 'false' ?> }">
                <div class="pankh-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-mortarboard me-2 text-primary" aria-hidden="true"></i>Learning</h2>
                </div>
                <div class="pankh-card__body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="field-default_course_access" class="form-label fw-medium">Default course access</label>
                            <select id="field-default_course_access" name="default_course_access" class="form-select<?= invalid_class('default_course_access') ?>">
                                <?php foreach (\App\Services\SettingsService::COURSE_ACCESS_OPTIONS as $option => $label): ?>
                                    <option value="<?= esc($option, 'attr') ?>"<?= $courseAccess === $option ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Pre-selected access type when creating a new course.</div>
                            <?= field_error('default_course_access') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="field-default_enrollment_status" class="form-label fw-medium">Default enrollment status</label>
                            <select id="field-default_enrollment_status" name="default_enrollment_status" class="form-select<?= invalid_class('default_enrollment_status') ?>">
                                <?php foreach (\App\Services\SettingsService::ENROLLMENT_STATUS_OPTIONS as $option => $label): ?>
                                    <option value="<?= esc($option, 'attr') ?>"<?= $enrollmentStatus === $option ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Initial status for free and manual enrollments. Paid enrollments activate immediately upon verified capture.</div>
                            <?= field_error('default_enrollment_status') ?>
                        </div>

                        <div class="col-12">
                            <input type="hidden" name="student_login_enabled" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="field-student_login_enabled"
                                       name="student_login_enabled" value="1" x-model="studentLogin"<?= $studentLoginOn ? ' checked' : '' ?>>
                                <label class="form-check-label fw-medium" for="field-student_login_enabled">Enable student login &amp; accounts</label>
                            </div>
                            <div class="form-text">Turn off if you sell courses via external payment or affiliate links without student login. Admin sign-in (<code>/admin/login</code>) is always available.</div>
                            <?= field_error('student_login_enabled') ?>
                        </div>

                        <div class="col-12" :class="!studentLogin && 'opacity-50'">
                            <input type="hidden" name="registration_enabled" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="field-registration_enabled"
                                       name="registration_enabled" value="1"<?= $registrationOn ? ' checked' : '' ?>>
                                <label class="form-check-label fw-medium" for="field-registration_enabled">Allow new students to register</label>
                            </div>
                            <div class="form-text">When off, the registration page is closed and only existing accounts can sign in. <span x-show="!studentLogin" x-cloak>(Automatically inactive while student login is disabled.)</span></div>
                            <?= field_error('registration_enabled') ?>
                        </div>
                    </div>
                </div>
            </section>

            <div class="d-flex justify-content-end mb-4">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save settings
                </button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
