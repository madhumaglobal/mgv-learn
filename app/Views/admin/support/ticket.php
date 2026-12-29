<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var string $pageTitle
 * @var string|null $pageSubtitle
 * @var array{name: string, url: string, email: string, phone: string, phoneTel: string, whatsappUrl: string, contactUrl: string, servicesUrl: string, portalLoginUrl: string, portalTicketsUrl: string} $vendor
 * @var array{id: string, name: string, email: string|null}|null $account
 * @var array<string, mixed> $ticket
 * @var string $statusLabel
 * @var string $statusClass
 * @var bool $canReply
 */
$messages = is_array($ticket['messages'] ?? null) ? $ticket['messages'] : [];
$ticketId = (string) ($ticket['id'] ?? '');
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<div class="mb-3 d-flex flex-wrap justify-content-between gap-2">
    <a href="<?= url_to('admin.support') ?>" class="text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to tickets</a>
    <span class="badge <?= esc($statusClass, 'attr') ?>"><?= esc($statusLabel) ?></span>
</div>

<div class="mgv-card mb-4">
    <div class="mgv-card__header">
        <h2 class="h6 fw-semibold mb-0">Progress</h2>
    </div>
    <div class="mgv-card__body">
        <ol class="mgv-support-progress">
            <?php
            $steps = [
                'open'                => 'Opened',
                'pending'             => 'In progress',
                'waiting_on_customer' => 'Waiting for you',
                'resolved'            => 'Resolved',
            ];
            $current = (string) ($ticket['status'] ?? 'open');
            $order   = array_keys($steps);
            $currentIndex = array_search($current === 'closed' ? 'resolved' : $current, $order, true);
            $currentIndex = $currentIndex === false ? 0 : $currentIndex;
            foreach ($steps as $key => $label):
                $index = array_search($key, $order, true);
                $done  = $index !== false && $index <= $currentIndex;
                ?>
                <li class="<?= $done ? 'is-done' : '' ?><?= $key === $current || ($current === 'closed' && $key === 'resolved') ? ' is-current' : '' ?>">
                    <strong><?= esc($label) ?></strong>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($current === 'closed'): ?>
            <p class="small text-muted-ink mb-0 mt-3">This ticket is closed.</p>
        <?php endif; ?>
    </div>
</div>

<div class="mgv-card mb-4">
    <div class="mgv-card__header">
        <h2 class="h6 fw-semibold mb-0">Conversation</h2>
    </div>
    <div class="mgv-card__body">
        <?php if ($messages === []): ?>
            <p class="text-muted-ink mb-0"><?= esc((string) ($ticket['body'] ?? '')) ?></p>
        <?php else: ?>
            <div class="mgv-support-thread">
                <?php foreach ($messages as $message): ?>
                    <?php
                    if (! is_array($message)) {
                        continue;
                    }
                    $authorType = (string) ($message['author_type'] ?? '');
                    $fromStaff  = $authorType === 'staff';
                    $authorName = (string) ($message['author_name'] ?? ($fromStaff ? '' : ($account['name'] ?? 'You')));
                    $when       = isset($message['created_at']) && is_string($message['created_at']) ? $message['created_at'] : null;
                    ?>
                    <article class="mgv-support-message<?= $fromStaff ? ' is-staff' : '' ?>">
                        <header>
                            <?php if ($authorName === '' || is_vendor_name($authorName)): ?>
                                <?= vendor_logo(24) ?>
                            <?php else: ?>
                                <strong><?= esc($authorName) ?></strong>
                            <?php endif; ?>
                            <?php if ($when !== null): ?>
                                <time class="text-muted-ink"><?= esc(format_datetime($when)) ?></time>
                            <?php endif; ?>
                        </header>
                        <div><?= nl2br(esc((string) ($message['body'] ?? ''))) ?></div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canReply): ?>
    <div class="mgv-card">
        <div class="mgv-card__header">
            <h2 class="h6 fw-semibold mb-0">Reply</h2>
        </div>
        <div class="mgv-card__body">
            <form method="post" action="<?= url_to('admin.support.reply', $ticketId) ?>" novalidate>
                <?= csrf_field() ?>
                <label for="support-reply" class="form-label fw-medium">Your reply</label>
                <textarea id="support-reply" name="message" rows="4" minlength="2" maxlength="5000" required
                          class="form-control<?= invalid_class('message') ?>"><?= esc((string) old('message', '', false)) ?></textarea>
                <?= field_error('message') ?>
                <div class="d-flex justify-content-end mt-3">
                    <button type="submit" class="btn btn-primary">Send reply</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
