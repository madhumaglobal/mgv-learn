<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $pages
 */
$newButton = '<a href="' . url_to('admin.pages.new') . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New page</a>';
$builtIn   = [
    ['icon' => 'bi-house', 'title' => 'Home', 'text' => 'Hero, featured courses, features, steps, and call-to-action sections.', 'url' => url_to('web.home'), 'editUrl' => url_to('admin.homepage'), 'editLabel' => 'Edit homepage'],
    ['icon' => 'bi-info-circle', 'title' => 'About', 'text' => 'Heading, story, action buttons, and sidebar highlights.', 'url' => url_to('web.about'), 'editUrl' => url_to('admin.pages.about'), 'editLabel' => 'Edit about'],
    ['icon' => 'bi-envelope', 'title' => 'Contact', 'text' => 'Heading, form button, sidebar tips, email, and phone.', 'url' => url_to('web.contact'), 'editUrl' => url_to('admin.pages.contact'), 'editLabel' => 'Edit contact'],
];
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $newButton], ['saveData' => false]) ?>

<div class="pankh-card mb-4">
    <div class="pankh-card__header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="h6 fw-semibold mb-0">Built-in pages</h2>
        <a href="<?= url_to('admin.settings') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear me-1" aria-hidden="true"></i>Settings</a>
    </div>
    <div class="pankh-card__body">
        <div class="row g-3">
            <?php foreach ($builtIn as $item): ?>
                <div class="col-md-4">
                    <div class="d-flex gap-3">
                        <span class="pankh-feature-icon"><i class="bi <?= esc($item['icon'], 'attr') ?>" aria-hidden="true"></i></span>
                        <div>
                            <div class="fw-semibold"><?= esc($item['title']) ?></div>
                            <div class="small text-secondary-ink mb-2"><?= esc($item['text']) ?></div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <a href="<?= esc($item['editUrl'], 'attr') ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i><?= esc($item['editLabel']) ?></a>
                                <a href="<?= esc($item['url'], 'attr') ?>" class="small text-decoration-none" target="_blank" rel="noopener">View <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="small text-muted-ink mt-3 mb-0">Edit each built-in page's sections and text directly using its Edit button above.</p>
    </div>
</div>

<?php if ($pages === []): ?>
    <div class="pankh-card">
        <div class="pankh-empty-state">
            <div class="pankh-empty-state__icon" aria-hidden="true"><i class="bi bi-file-earmark-text"></i></div>
            <h2 class="pankh-empty-state__title">No custom pages yet</h2>
            <p class="pankh-empty-state__text mb-3">Create pages such as Privacy Policy, Terms, or FAQ, then add them to your menu or footer.</p>
            <?= $newButton ?>
        </div>
    </div>
<?php else: ?>
    <div class="pankh-card">
        <div class="pankh-card__header"><h2 class="h6 fw-semibold mb-0">Custom pages</h2></div>
        <div class="table-responsive">
            <table class="table pankh-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Page</th>
                        <th scope="col">Status</th>
                        <th scope="col">Footer</th>
                        <th scope="col" class="text-nowrap">Updated</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pages as $row): ?>
                        <tr>
                            <td>
                                <a href="<?= url_to('admin.pages.edit', (int) $row['id']) ?>" class="fw-medium text-dark text-decoration-none"><?= esc($row['title']) ?></a>
                                <div class="small text-muted-ink font-monospace">/p/<?= esc($row['slug']) ?></div>
                            </td>
                            <td><?= status_badge($row['status']) ?></td>
                            <td><?= (int) $row['show_in_footer'] === 1 ? '<i class="bi bi-check2 text-success" aria-label="Shown in footer"></i>' : '<span class="text-muted-ink">—</span>' ?></td>
                            <td class="small text-nowrap"><?= esc(format_datetime($row['updated_at'] ?? $row['created_at'], 'M j, Y')) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ($row['status'] === 'published'): ?>
                                    <a href="<?= url_to('web.page', $row['slug']) ?>" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" title="View page">
                                        <i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">View <?= esc($row['title']) ?></span>
                                    </a>
                                <?php endif; ?>
                                <a href="<?= url_to('admin.pages.edit', (int) $row['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Edit page">
                                    <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Edit <?= esc($row['title']) ?></span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
