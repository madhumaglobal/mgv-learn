<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<?php if ($students === []): ?>
    <?= view('partials/empty_state', [
        'icon'  => 'bi-people',
        'title' => 'No students yet',
        'text'  => 'Students who register on your site will appear here.',
    ]) ?>
<?php else: ?>
    <div class="pankh-card">
        <div class="table-responsive">
            <table class="table pankh-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Enrollments</th>
                        <th scope="col" class="text-nowrap">Joined</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <tr>
                            <td class="fw-medium"><?= esc($student['name']) ?></td>
                            <td><?= esc($student['email']) ?></td>
                            <td><?= status_badge($student['status']) ?></td>
                            <td class="text-end"><?= esc(number_format((int) $student['enrollment_count'])) ?></td>
                            <td class="small text-nowrap"><?= esc(format_datetime($student['created_at'], 'M j, Y')) ?></td>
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
