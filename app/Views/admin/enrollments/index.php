<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $enrollments
 * @var \CodeIgniter\Pager\Pager    $pager
 * @var string                     $search
 * @var list<array<string, mixed>> $courses Published and draft courses for manual enrollment
 */
$selectedCourse = (string) old('course_id', '', false);
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>

<div class="pankh-card mb-4">
    <div class="pankh-card__header">
        <h2 class="h6 fw-semibold mb-0">Enroll a student</h2>
        <div class="small text-muted-ink">Grant access to any course, free or paid — for example after an offline payment.</div>
    </div>
    <div class="pankh-card__body">
        <?php if ($courses === []): ?>
            <p class="small text-muted-ink mb-0">Create a course first. Archived courses cannot take new enrollments.</p>
        <?php else: ?>
            <form method="post" action="<?= url_to('admin.enrollments.create') ?>" class="row g-3 align-items-start" novalidate>
                <?= csrf_field() ?>
                <div class="col-md-5">
                    <label for="enroll-email" class="form-label fw-medium">Student email</label>
                    <input type="email" id="enroll-email" name="email" maxlength="191" required placeholder="student@example.com"
                           value="<?= esc((string) old('email', '', false), 'attr') ?>" class="form-control<?= invalid_class('email') ?>">
                    <?= field_error('email') ?>
                </div>
                <div class="col-md-5">
                    <label for="enroll-course" class="form-label fw-medium">Course</label>
                    <select id="enroll-course" name="course_id" required class="form-select<?= invalid_class('course_id') ?>">
                        <option value="">Choose a course…</option>
                        <?php foreach ($courses as $course): ?>
                            <option value="<?= (int) $course['id'] ?>"<?= $selectedCourse === (string) $course['id'] ? ' selected' : '' ?>>
                                <?= esc($course['title']) ?> (<?= esc($course['access_type'] === 'free' ? 'Free' : 'Paid') ?><?= $course['status'] === 'draft' ? ', draft' : '' ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error('course_id') ?>
                </div>
                <div class="col-md-2 d-grid">
                    <label class="form-label d-none d-md-block">&nbsp;</label>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Enroll</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<form method="get" action="<?= url_to('admin.enrollments') ?>" class="d-flex gap-2 mb-3" role="search" style="max-width: 460px;">
    <label for="enrollment-search" class="visually-hidden">Search enrollments</label>
    <input type="search" id="enrollment-search" name="q" value="<?= esc($search, 'attr') ?>" maxlength="100" placeholder="Search student or course" class="form-control">
    <button type="submit" class="btn btn-outline-secondary" aria-label="Search"><i class="bi bi-search" aria-hidden="true"></i></button>
</form>

<?php if ($enrollments === []): ?>
    <?= view('partials/empty_state', $search !== '' ? [
        'icon'  => 'bi-search',
        'title' => 'No enrollments match your search',
        'text'  => 'Try a different student name, email, or course title.',
    ] : [
        'icon'  => 'bi-person-check',
        'title' => 'No enrollments yet',
        'text'  => 'Enrollments are created when students join free courses, complete a purchase, or are enrolled above.',
    ], ['saveData' => false]) ?>
<?php else: ?>
    <div class="pankh-card">
        <div class="table-responsive">
            <table class="table pankh-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Student</th>
                        <th scope="col">Course</th>
                        <th scope="col">Type</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-nowrap">Activity</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($enrollments as $row): ?>
                        <?php $suspended = $row['status'] === 'suspended' || $row['status'] === 'revoked'; ?>
                        <tr>
                            <td>
                                <div class="fw-medium"><?= esc($row['student_name']) ?></div>
                                <div class="small text-muted-ink"><?= esc($row['student_email']) ?></div>
                            </td>
                            <td style="min-width: 12rem;"><?= esc($row['course_title']) ?></td>
                            <td>
                                <?= status_badge($row['enrollment_type']) ?>
                                <?php if (! empty($row['order_number'])): ?>
                                    <div class="small font-monospace text-muted-ink text-nowrap mt-1"><?= esc($row['order_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($row['status']) ?></td>
                            <td class="small text-nowrap">
                                <div>Enrolled <?= esc(format_datetime($row['enrolled_at'], 'M j, Y')) ?></div>
                                <div class="text-muted-ink">
                                    <?= empty($row['last_accessed_at']) ? 'Not started' : 'Studied ' . esc(format_datetime($row['last_accessed_at'], 'M j, Y')) ?>
                                </div>
                            </td>
                            <td class="text-end">
                                <form method="post" action="<?= url_to('admin.enrollments.status', (int) $row['id']) ?>" class="d-inline"
                                      x-data @submit="confirm($el.dataset.confirm) || $event.preventDefault()"
                                      data-confirm="<?= esc($suspended ? 'Restore this student\'s access to the course?' : 'Suspend this student\'s access to the course?', 'attr') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="status" value="<?= $suspended ? 'active' : 'suspended' ?>">
                                    <button type="submit" class="btn btn-sm <?= $suspended ? 'btn-outline-success' : 'btn-outline-secondary' ?> text-nowrap">
                                        <?= $suspended ? 'Restore access' : 'Suspend' ?>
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
