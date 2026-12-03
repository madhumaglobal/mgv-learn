<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed> $enquiry
 */
$subject = $enquiry['subject'] !== '' ? (string) $enquiry['subject'] : 'Your message';
$mailto  = 'mailto:' . $enquiry['email'] . '?' . http_build_query(['subject' => 'Re: ' . $subject], '', '&', PHP_QUERY_RFC3986);
?>
<?= view('partials/page_header', [
    'pageTitle'    => $pageTitle,
    'pageSubtitle' => $pageSubtitle,
    'actionsHtml'  => '<a href="' . url_to('admin.enquiries') . '" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>All enquiries</a>',
], ['saveData' => false]) ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="pankh-card">
            <div class="pankh-card__header d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <div class="fw-semibold"><?= esc($enquiry['name']) ?></div>
                    <a href="<?= esc($mailto, 'attr') ?>" class="small"><?= esc($enquiry['email']) ?></a>
                </div>
                <div class="small text-muted-ink text-md-end"><?= esc(format_datetime($enquiry['created_at'])) ?></div>
            </div>
            <div class="pankh-card__body">
                <h2 class="h6 fw-bold"><?= esc($enquiry['subject'] !== '' ? $enquiry['subject'] : '(no subject)') ?></h2>
                <div class="text-break"><?= format_paragraphs((string) $enquiry['message']) ?></div>
            </div>
            <div class="pankh-card__header border-top border-bottom-0 d-flex flex-wrap justify-content-between gap-2">
                <div class="d-flex gap-2">
                    <form method="post" action="<?= url_to('admin.enquiries.read', (int) $enquiry['id']) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Mark as unread</button>
                    </form>
                    <form method="post" action="<?= url_to('admin.enquiries.delete', (int) $enquiry['id']) ?>" onsubmit="return confirm('Delete this enquiry permanently?');">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                    </form>
                </div>
                <a href="<?= esc($mailto, 'attr') ?>" class="btn btn-primary"><i class="bi bi-reply me-1" aria-hidden="true"></i>Reply by email</a>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="pankh-card">
            <div class="pankh-card__body">
                <h2 class="h6 fw-bold mb-3">Details</h2>
                <dl class="small mb-0">
                    <dt>Status</dt>
                    <dd><?= status_badge($enquiry['status']) ?></dd>
                    <dt>Email alert</dt>
                    <dd>
                        <?= match ($enquiry['notification_status']) {
                            'sent'   => 'Sent to the site owner',
                            'failed' => 'Could not be delivered — check Email settings',
                            default  => 'Not sent',
                        } ?>
                    </dd>
                    <dt>Signed-in student</dt>
                    <dd><?= $enquiry['user_id'] !== null ? 'Yes (user #' . (int) $enquiry['user_id'] . ')' : 'No — guest visitor' ?></dd>
                    <?php if (! empty($enquiry['ip_address'])): ?>
                        <dt>IP address</dt>
                        <dd class="mb-0 font-monospace"><?= esc($enquiry['ip_address']) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
