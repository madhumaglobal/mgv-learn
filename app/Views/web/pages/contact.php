<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, string|null> $contact
 * @var string|null                $supportEmail
 * @var string                     $defaultSubject Prefilled from ?course=
 */
$c = static fn (string $key, string $fallback = ''): string => trim((string) ($contact[$key] ?? $fallback));

$heroTitle    = $c('contact_hero_title', 'Contact us');
$heroSubtitle = $c('contact_hero_subtitle');
$submitLabel  = $c('contact_submit_label', 'Send message');
$showSidebar  = ($contact['contact_show_sidebar'] ?? '1') === '1';

$tipIcons = ['bi-journal-bookmark', 'bi-person-check', 'bi-key'];
$tips     = [];
for ($i = 1; $i <= 3; $i++) {
    $tip = $c('contact_tip_' . $i);
    if ($tip !== '') {
        $tips[] = ['icon' => $tipIcons[$i - 1], 'text' => $tip];
    }
}

$emailPrefix = $c('contact_email_prefix', 'Prefer email? Write to');
$phoneLabel  = $c('contact_phone_label', 'Phone:');
?>
<section class="pankh-page-hero">
    <div class="container">
        <h1 class="h2 fw-bold mb-2"><?= esc($heroTitle) ?></h1>
        <?php if ($heroSubtitle !== ''): ?>
            <p class="lead text-secondary-ink mb-0"><?= esc($heroSubtitle) ?></p>
        <?php endif; ?>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row g-4 g-lg-5">
            <div class="<?= $showSidebar ? 'col-lg-7' : 'col-lg-9' ?>">
                <form method="post" action="<?= url_to('web.contact.send') ?>" class="pankh-card" novalidate>
                    <?= csrf_field() ?>
                    <div class="pankh-card__body p-4">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="contact-name" class="form-label fw-medium">Your name</label>
                                <input type="text" id="contact-name" name="name" maxlength="100" required autocomplete="name"
                                       value="<?= esc((string) old('name', '', false), 'attr') ?>" class="form-control<?= invalid_class('name') ?>">
                                <?= field_error('name') ?>
                            </div>
                            <div class="col-md-6">
                                <label for="contact-email" class="form-label fw-medium">Email</label>
                                <input type="email" id="contact-email" name="email" maxlength="191" required autocomplete="email"
                                       value="<?= esc((string) old('email', '', false), 'attr') ?>" class="form-control<?= invalid_class('email') ?>">
                                <?= field_error('email') ?>
                            </div>
                            <div class="col-12">
                                <label for="contact-subject" class="form-label fw-medium">Subject <span class="text-muted-ink fw-normal">(optional)</span></label>
                                <input type="text" id="contact-subject" name="subject" maxlength="150"
                                       value="<?= esc((string) old('subject', $defaultSubject, false), 'attr') ?>" class="form-control<?= invalid_class('subject') ?>">
                                <?= field_error('subject') ?>
                            </div>
                            <div class="col-12">
                                <label for="contact-message" class="form-label fw-medium">Message</label>
                                <textarea id="contact-message" name="message" rows="6" minlength="10" maxlength="5000" required
                                          class="form-control<?= invalid_class('message') ?>"><?= esc((string) old('message', '', false)) ?></textarea>
                                <?= field_error('message') ?>
                            </div>
                            <div class="pankh-hp" aria-hidden="true">
                                <label for="contact-website">Leave this field empty</label>
                                <input type="text" id="contact-website" name="website" tabindex="-1" autocomplete="off">
                            </div>
                        </div>
                    </div>
                    <div class="pankh-card__header border-top border-bottom-0 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i><?= esc($submitLabel) ?></button>
                    </div>
                </form>
            </div>

            <?php if ($showSidebar): ?>
                <div class="col-lg-5">
                    <div class="pankh-card">
                        <div class="pankh-card__body p-4">
                            <?php if ($c('contact_sidebar_title') !== ''): ?>
                                <h2 class="h6 fw-bold mb-3"><?= esc($c('contact_sidebar_title')) ?></h2>
                            <?php endif; ?>
                            <?php if ($tips !== []): ?>
                                <ul class="list-unstyled small text-secondary-ink d-flex flex-column gap-3 mb-0">
                                    <?php foreach ($tips as $tip): ?>
                                        <li class="d-flex gap-2"><i class="bi <?= esc($tip['icon'], 'attr') ?> text-primary" aria-hidden="true"></i><span><?= esc($tip['text']) ?></span></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if ($supportEmail !== null): ?>
                                <hr>
                                <p class="small mb-0"><?= esc($emailPrefix) ?> <a href="mailto:<?= esc($supportEmail, 'attr') ?>"><?= esc($supportEmail) ?></a>.</p>
                            <?php endif; ?>
                            <?php if (! empty($contactPhone)): ?>
                                <hr>
                                <p class="small mb-0">
                                    <i class="bi bi-telephone me-1 text-primary" aria-hidden="true"></i>
                                    <?= esc($phoneLabel) ?> <a href="tel:<?= esc(preg_replace('/[^0-9+]/', '', $contactPhone) ?? '', 'attr') ?>"><?= esc($contactPhone) ?></a>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
