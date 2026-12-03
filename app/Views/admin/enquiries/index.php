<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>>   $enquiries
 * @var \CodeIgniter\Pager\Pager     $pager
 * @var array<string, int>           $counts
 * @var string                       $search
 * @var string                       $status
 * @var bool                         $mailReady
 */
$tabs = ['' => ['All', $counts['all']], 'new' => ['Unread', $counts['new']], 'read' => ['Read', $counts['read']]];
$tabUrl = static fn (string $tab): string => url_to('admin.enquiries') . ($tab !== '' || $search !== '' ? '?' . http_build_query(array_filter(['status' => $tab, 'q' => $search], static fn ($v) => $v !== '')) : '');
?>
<?= view('partials/page_header', [
    'pageTitle'    => $pageTitle,
    'pageSubtitle' => $pageSubtitle,
    'actionsHtml'  => '<a href="' . url_to('admin.email') . '" class="btn btn-outline-secondary"><i class="bi bi-envelope-at me-1" aria-hidden="true"></i>Email settings</a>',
], ['saveData' => false]) ?>

<?php if (! $mailReady): ?>
    <div class="alert alert-info d-flex gap-2" role="status">
        <i class="bi bi-info-circle mt-1" aria-hidden="true"></i>
        <div>Enquiries are saved here. To also get them in your inbox, <a href="<?= url_to('admin.email') ?>">set up outgoing email</a>.</div>
    </div>
<?php endif; ?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <ul class="nav nav-pills gap-1" aria-label="Filter enquiries">
        <?php foreach ($tabs as $key => [$label, $count]): ?>
            <li class="nav-item">
                <a class="nav-link py-1 px-3<?= $status === (string) $key ? ' active' : '' ?>" href="<?= esc($tabUrl((string) $key), 'attr') ?>"<?= $status === (string) $key ? ' aria-current="page"' : '' ?>>
                    <?= esc($label) ?> <span class="opacity-75">(<?= (int) $count ?>)</span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <form method="get" action="<?= url_to('admin.enquiries') ?>" class="d-flex gap-2" role="search">
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= esc($status, 'attr') ?>"><?php endif; ?>
        <input type="search" name="q" maxlength="100" value="<?= esc($search, 'attr') ?>" placeholder="Search name, email, message" class="form-control" aria-label="Search enquiries">
        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Search</span></button>
    </form>
</div>

<?php if ($enquiries === []): ?>
    <?= view('partials/empty_state', [
        'icon'  => 'bi-inbox',
        'title' => ($search !== '' || $status !== '') ? 'No matching enquiries' : 'No enquiries yet',
        'text'  => ($search !== '' || $status !== '') ? 'Try a different search or filter.' : 'Messages sent through your Contact page will appear here.',
    ], ['saveData' => false]) ?>
<?php else: ?>
    <div class="pankh-card">
        <div class="table-responsive">
            <table class="table pankh-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">From</th>
                        <th scope="col">Message</th>
                        <th scope="col">Alert email</th>
                        <th scope="col" class="text-nowrap">Received</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($enquiries as $row): ?>
                        <?php $isNew = $row['status'] === 'new'; $showUrl = url_to('admin.enquiries.show', (int) $row['id']); ?>
                        <tr>
                            <td>
                                <a href="<?= $showUrl ?>" class="text-decoration-none text-dark <?= $isNew ? 'fw-bold' : 'fw-medium' ?>">
                                    <?php if ($isNew): ?><span class="badge text-bg-primary me-1">New</span><?php endif; ?><?= esc($row['name']) ?>
                                </a>
                                <div class="small text-muted-ink"><?= esc($row['email']) ?></div>
                            </td>
                            <td style="max-width: 28rem;">
                                <div class="<?= $isNew ? 'fw-semibold' : '' ?> text-truncate"><?= esc($row['subject'] !== '' ? $row['subject'] : '(no subject)') ?></div>
                                <div class="small text-muted-ink text-truncate"><?= esc(mb_strimwidth(preg_replace('/\s+/', ' ', (string) $row['message']) ?? '', 0, 140, '…')) ?></div>
                            </td>
                            <td class="small">
                                <?php if ($row['notification_status'] === 'sent'): ?>
                                    <span class="text-success"><i class="bi bi-check2" aria-hidden="true"></i> Sent</span>
                                <?php elseif ($row['notification_status'] === 'failed'): ?>
                                    <span class="text-danger" title="The email alert could not be delivered. The enquiry is saved here."><i class="bi bi-exclamation-circle" aria-hidden="true"></i> Failed</span>
                                <?php else: ?>
                                    <span class="text-muted-ink">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-nowrap"><?= esc(format_datetime($row['created_at'])) ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= $showUrl ?>" class="btn btn-sm btn-outline-secondary" title="Open"><i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Open enquiry from <?= esc($row['name']) ?></span></a>
                                <form method="post" action="<?= url_to('admin.enquiries.read', (int) $row['id']) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="<?= $isNew ? 'Mark as read' : 'Mark as unread' ?>">
                                        <i class="bi <?= $isNew ? 'bi-envelope-open' : 'bi-envelope' ?>" aria-hidden="true"></i><span class="visually-hidden"><?= $isNew ? 'Mark as read' : 'Mark as unread' ?></span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pager->getPageCount() > 1): ?>
        <div class="mt-4"><?= $pager->links('default', 'bootstrap') ?></div>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
