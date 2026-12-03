<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $posts
 */
$newButton = '<a href="' . url_to('admin.blog.new') . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New post</a>';
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $newButton], ['saveData' => false]) ?>

<?php if ($posts === []): ?>
    <div class="mgv-card">
        <div class="mgv-empty-state">
            <div class="mgv-empty-state__icon" aria-hidden="true"><i class="bi bi-newspaper"></i></div>
            <h2 class="mgv-empty-state__title">No posts yet</h2>
            <p class="mgv-empty-state__text mb-3">Write an article, add a featured image, and publish it at /blog.</p>
            <?= $newButton ?>
        </div>
    </div>
<?php else: ?>
    <div class="mgv-card">
        <div class="table-responsive">
            <table class="table mgv-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Post</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-nowrap">Updated</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($posts as $row): ?>
                        <tr>
                            <td>
                                <a href="<?= url_to('admin.blog.edit', (int) $row['id']) ?>" class="fw-medium text-dark text-decoration-none"><?= esc($row['title']) ?></a>
                                <div class="small text-muted-ink font-monospace">/blog/<?= esc($row['slug']) ?></div>
                            </td>
                            <td><?= status_badge($row['status']) ?></td>
                            <td class="small text-nowrap"><?= esc(format_datetime($row['updated_at'] ?? $row['created_at'], 'M j, Y')) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ($row['status'] === 'published'): ?>
                                    <a href="<?= url_to('web.blog.show', $row['slug']) ?>" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" title="View post">
                                        <i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">View <?= esc($row['title']) ?></span>
                                    </a>
                                <?php endif; ?>
                                <a href="<?= url_to('admin.blog.edit', (int) $row['id']) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
