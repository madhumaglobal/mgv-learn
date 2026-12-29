<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var string $pageTitle
 * @var string|null $pageSubtitle
 * @var array{name: string, url: string, email: string, phone: string, phoneTel: string, whatsappUrl: string, contactUrl: string, servicesUrl: string, portalLoginUrl: string, portalTicketsUrl: string} $vendor
 * @var list<array{slug: string, name: string, summary: string, url: string, icon: string}> $services
 * @var array{id: string, name: string, email: string|null}|null $account
 * @var string $prefillService
 * @var string $prefillType
 */
$oldVal  = static fn (string $key, string $fallback = ''): string => (string) old($key, $fallback, false);
$oldAttr = static fn (string $key, string $fallback = ''): string => esc($oldVal($key, $fallback), 'attr');
$type    = $oldVal('type', $prefillType);
$service = $oldVal('service', $prefillService);
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<div class="mb-3">
    <a href="<?= url_to('admin.support') ?>" class="text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to tickets</a>
</div>

<div class="mgv-card" x-data="{ type: '<?= esc($type, 'js') ?>', service: '<?= esc($service, 'js') ?>' }">
    <div class="mgv-card__header d-flex align-items-center gap-2">
        <?= vendor_logo() ?>
        <h2 class="h6 fw-semibold mb-0"><?= isset($account['name']) ? 'New ticket for ' . esc($account['name']) : 'New ticket' ?></h2>
    </div>
    <div class="mgv-card__body">
        <form method="post" action="<?= url_to('admin.support.create') ?>" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <span class="form-label fw-medium d-block">I need</span>
                <div class="mgv-support-choice" role="radiogroup" aria-label="Request type">
                    <label class="mgv-support-choice__option<?= $type !== 'service' ? ' is-active' : '' ?>" :class="{ 'is-active': type === 'support' }">
                        <input class="visually-hidden" type="radio" name="type" id="type-support" value="support"
                               x-model="type" <?= $type !== 'service' ? 'checked' : '' ?>>
                        <i class="bi bi-life-preserver" aria-hidden="true"></i>
                        <span>
                            <strong>Product support</strong>
                            <small>Help with this MGV Learn site, setup, or your license.</small>
                        </span>
                    </label>
                    <label class="mgv-support-choice__option<?= $type === 'service' ? ' is-active' : '' ?>" :class="{ 'is-active': type === 'service' }">
                        <input class="visually-hidden" type="radio" name="type" id="type-service" value="service"
                               x-model="type" <?= $type === 'service' ? 'checked' : '' ?>>
                        <i class="bi bi-briefcase" aria-hidden="true"></i>
                        <span>
                            <strong>Order a service</strong>
                            <small>Ask our team to quote setup, custom work, or another service.</small>
                        </span>
                    </label>
                </div>
                <?= field_error('type') ?>
            </div>
            <div class="mb-3" x-show="type === 'service'" <?= $type === 'service' ? '' : 'x-cloak' ?>>
                <label for="support-service" class="form-label fw-medium">Service</label>
                <select id="support-service" name="service" class="form-select<?= invalid_class('service') ?>"
                        x-model="service" :required="type === 'service'">
                    <option value="">Choose a service</option>
                    <?php foreach ($services as $item): ?>
                        <option value="<?= esc($item['slug'], 'attr') ?>"<?= $service === $item['slug'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error('service') ?>
            </div>
            <div class="mb-3">
                <label for="support-subject" class="form-label fw-medium">Subject</label>
                <input type="text" id="support-subject" name="subject" maxlength="150" required
                       value="<?= $oldAttr('subject') ?>" class="form-control<?= invalid_class('subject') ?>">
                <?= field_error('subject') ?>
            </div>
            <div class="mb-3">
                <label for="support-message" class="form-label fw-medium">Message</label>
                <textarea id="support-message" name="message" rows="6" minlength="10" maxlength="5000" required
                          class="form-control<?= invalid_class('message') ?>"><?= esc($oldVal('message')) ?></textarea>
                <div class="form-text">Include what you already tried. Site name, URL, and MGV Learn version are attached automatically.</div>
                <?= field_error('message') ?>
            </div>
            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary">Create ticket</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
