<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, string|null>  $values
 * @var bool                        $envLocked   .env already defines the sender
 * @var bool                        $configured  Outgoing email can be sent
 * @var bool                        $hasPassword An SMTP password is stored
 * @var bool                        $canEncrypt
 * @var array<string, string>       $protocols
 * @var array<string, string>       $encryptions
 * @var string                      $testTo
 */
$oldVal  = static fn (string $key, string $fallback = ''): string => (string) old($key, $values[$key] ?? $fallback, false);
$oldAttr = static fn (string $key, string $fallback = ''): string => esc($oldVal($key, $fallback), 'attr');

$protocol   = $oldVal('mail_protocol', 'smtp');
$encryption = $oldVal('smtp_encryption', 'tls');
$notifyOn   = $oldVal('contact_notify', '1') === '1';
$replyOn    = $oldVal('contact_autoreply', '0') === '1';
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>

<div class="row g-4">
    <div class="col-xl-9">
        <?php if ($envLocked): ?>
            <div class="alert alert-info d-flex gap-2" role="status">
                <i class="bi bi-info-circle mt-1" aria-hidden="true"></i>
                <div>Outgoing email is configured on the server (<code>email.*</code> in <code>.env</code>), so the sender and SMTP fields below are managed there. The contact-form options still apply.</div>
            </div>
        <?php elseif (! $configured): ?>
            <div class="alert alert-warning d-flex gap-2" role="status">
                <i class="bi bi-exclamation-triangle mt-1" aria-hidden="true"></i>
                <div>Outgoing email is not set up yet. Contact-form enquiries are still saved in <a href="<?= url_to('admin.enquiries') ?>">Enquiries</a>, but password-reset emails and enquiry alerts cannot be sent.</div>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= url_to('admin.email.update') ?>" novalidate x-data="{ protocol: '<?= esc($protocol, 'js') ?>' }">
            <?= csrf_field() ?>

            <section class="pankh-card mb-4">
                <div class="pankh-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-send-check me-2 text-primary" aria-hidden="true"></i>Sender &amp; SMTP</h2>
                </div>
                <div class="pankh-card__body">
                    <fieldset class="row g-3" <?= $envLocked ? 'disabled' : '' ?>>
                        <div class="col-md-6">
                            <label for="field-mail_from_email" class="form-label fw-medium">From email</label>
                            <input type="email" id="field-mail_from_email" name="mail_from_email" maxlength="191" autocomplete="off" placeholder="no-reply@yourdomain.com"
                                   value="<?= $oldAttr('mail_from_email') ?>" class="form-control<?= invalid_class('mail_from_email') ?>">
                            <div class="form-text">Messages are sent from this address. Use one on your own domain for best delivery.</div>
                            <?= field_error('mail_from_email') ?>
                        </div>
                        <div class="col-md-6">
                            <label for="field-mail_from_name" class="form-label fw-medium">From name <span class="text-muted-ink fw-normal">(optional)</span></label>
                            <input type="text" id="field-mail_from_name" name="mail_from_name" maxlength="100"
                                   value="<?= $oldAttr('mail_from_name') ?>" class="form-control<?= invalid_class('mail_from_name') ?>">
                            <div class="form-text">Defaults to the website name.</div>
                            <?= field_error('mail_from_name') ?>
                        </div>

                        <div class="col-12">
                            <label for="field-mail_protocol" class="form-label fw-medium">Send method</label>
                            <select id="field-mail_protocol" name="mail_protocol" x-model="protocol" class="form-select<?= invalid_class('mail_protocol') ?>">
                                <?php foreach ($protocols as $value => $label): ?>
                                    <option value="<?= esc($value, 'attr') ?>"<?= $protocol === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= field_error('mail_protocol') ?>
                        </div>

                        <div class="col-12" x-show="protocol === 'smtp'" <?= $protocol === 'smtp' ? '' : 'x-cloak' ?>>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label for="field-smtp_host" class="form-label fw-medium">SMTP host</label>
                                    <input type="text" id="field-smtp_host" name="smtp_host" maxlength="255" autocomplete="off" placeholder="smtp.gmail.com"
                                           value="<?= $oldAttr('smtp_host') ?>" class="form-control<?= invalid_class('smtp_host') ?>">
                                    <?= field_error('smtp_host') ?>
                                </div>
                                <div class="col-md-4">
                                    <label for="field-smtp_port" class="form-label fw-medium">Port</label>
                                    <input type="number" id="field-smtp_port" name="smtp_port" min="1" max="65535"
                                           value="<?= $oldAttr('smtp_port', '587') ?>" class="form-control<?= invalid_class('smtp_port') ?>">
                                    <?= field_error('smtp_port') ?>
                                </div>
                                <div class="col-md-6">
                                    <label for="field-smtp_encryption" class="form-label fw-medium">Encryption</label>
                                    <select id="field-smtp_encryption" name="smtp_encryption" class="form-select<?= invalid_class('smtp_encryption') ?>">
                                        <?php foreach ($encryptions as $value => $label): ?>
                                            <option value="<?= esc($value, 'attr') ?>"<?= $encryption === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= field_error('smtp_encryption') ?>
                                </div>
                                <div class="col-md-6">
                                    <label for="field-smtp_username" class="form-label fw-medium">Username <span class="text-muted-ink fw-normal">(if required)</span></label>
                                    <input type="text" id="field-smtp_username" name="smtp_username" maxlength="191" autocomplete="off"
                                           value="<?= $oldAttr('smtp_username') ?>" class="form-control<?= invalid_class('smtp_username') ?>">
                                    <?= field_error('smtp_username') ?>
                                </div>
                                <div class="col-12">
                                    <label for="field-smtp_password" class="form-label fw-medium">Password <span class="text-muted-ink fw-normal">(or app password)</span></label>
                                    <input type="password" id="field-smtp_password" name="smtp_password" maxlength="200" autocomplete="new-password"
                                           placeholder="<?= $hasPassword ? 'Leave blank to keep the stored password' : 'Enter SMTP password' ?>"
                                           class="form-control font-monospace<?= invalid_class('smtp_password') ?>">
                                    <div class="form-text">
                                        Stored encrypted and never shown again.
                                        <?php if (! $canEncrypt): ?>
                                            <strong>Set <code>encryption.key</code> in <code>.env</code> to be able to store it.</strong>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($hasPassword): ?>
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="checkbox" id="field-clear_smtp_password" name="clear_smtp_password" value="1">
                                            <label class="form-check-label small text-muted-ink" for="field-clear_smtp_password">Clear stored password</label>
                                        </div>
                                    <?php endif; ?>
                                    <?= field_error('smtp_password') ?>
                                </div>
                            </div>
                        </div>
                    </fieldset>
                </div>
            </section>

            <section class="pankh-card mb-4">
                <div class="pankh-card__header">
                    <h2 class="h6 fw-semibold mb-0"><i class="bi bi-inbox me-2 text-primary" aria-hidden="true"></i>Contact form</h2>
                </div>
                <div class="pankh-card__body">
                    <p class="small text-secondary-ink">Every message sent through the Contact page is saved under <a href="<?= url_to('admin.enquiries') ?>">Enquiries</a>. You can also receive a copy by email.</p>
                    <div class="row g-3">
                        <div class="col-12">
                            <input type="hidden" name="contact_notify" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="field-contact_notify" name="contact_notify" value="1"<?= $notifyOn ? ' checked' : '' ?>>
                                <label class="form-check-label fw-medium" for="field-contact_notify">Email me when a new enquiry arrives</label>
                            </div>
                            <?= field_error('contact_notify') ?>
                        </div>
                        <div class="col-md-8">
                            <label for="field-contact_notify_email" class="form-label fw-medium">Send enquiries to</label>
                            <input type="email" id="field-contact_notify_email" name="contact_notify_email" maxlength="191"
                                   placeholder="<?= esc((string) ($values['support_email'] ?? ''), 'attr') ?>"
                                   value="<?= $oldAttr('contact_notify_email') ?>" class="form-control<?= invalid_class('contact_notify_email') ?>">
                            <div class="form-text">Leave blank to use the contact email from <a href="<?= url_to('admin.settings') ?>">Settings</a>. Replying to the alert replies to the visitor.</div>
                            <?= field_error('contact_notify_email') ?>
                        </div>
                        <div class="col-12">
                            <input type="hidden" name="contact_autoreply" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="field-contact_autoreply" name="contact_autoreply" value="1"<?= $replyOn ? ' checked' : '' ?>>
                                <label class="form-check-label fw-medium" for="field-contact_autoreply">Send visitors an automatic “we received your message” email</label>
                            </div>
                            <?= field_error('contact_autoreply') ?>
                        </div>
                    </div>
                </div>
                <div class="pankh-card__header border-top border-bottom-0 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save email settings</button>
                </div>
            </section>
        </form>

        <section class="pankh-card mb-4">
            <div class="pankh-card__header">
                <h2 class="h6 fw-semibold mb-0"><i class="bi bi-envelope-check me-2 text-primary" aria-hidden="true"></i>Send a test email</h2>
            </div>
            <form method="post" action="<?= url_to('admin.email.test') ?>" novalidate>
                <?= csrf_field() ?>
                <div class="pankh-card__body">
                    <p class="small text-secondary-ink">Uses the <strong>saved</strong> settings above. Save any changes first.</p>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-8">
                            <label for="field-test_to" class="form-label fw-medium">Send to</label>
                            <input type="email" id="field-test_to" name="test_to" maxlength="191" required
                                   value="<?= esc($testTo, 'attr') ?>" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-outline-primary w-100"<?= $configured ? '' : ' disabled' ?>><i class="bi bi-send me-1" aria-hidden="true"></i>Send test</button>
                        </div>
                    </div>
                </div>
            </form>
        </section>
    </div>

    <div class="col-xl-3">
        <div class="pankh-card">
            <div class="pankh-card__body">
                <h2 class="h6 fw-bold mb-3">Common SMTP settings</h2>
                <ul class="list-unstyled small text-secondary-ink d-flex flex-column gap-2 mb-0">
                    <li><strong>Gmail:</strong> smtp.gmail.com · 587 · TLS · use an <em>App password</em></li>
                    <li><strong>Outlook / 365:</strong> smtp.office365.com · 587 · TLS</li>
                    <li><strong>Zoho:</strong> smtp.zoho.com · 587 · TLS</li>
                    <li><strong>Brevo:</strong> smtp-relay.brevo.com · 587 · TLS</li>
                    <li><strong>Amazon SES:</strong> email-smtp.&lt;region&gt;.amazonaws.com · 587 · TLS</li>
                </ul>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
