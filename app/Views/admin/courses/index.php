<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $courses
 * @var array<string, int>         $counts
 * @var string                     $search
 * @var string                     $status
 */
$filters = ['' => 'All', 'draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'];
$filterUrl = static function (string $value) use ($search): string {
    $query = array_filter(['q' => $search, 'status' => $value], static fn (string $v): bool => $v !== '');

    return url_to('admin.courses') . ($query !== [] ? '?' . http_build_query($query) : '');
};
$newButton = '<a href="' . url_to('admin.courses.new') . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New course</a>';
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle, 'actionsHtml' => $newButton], ['saveData' => false]) ?>

<div class="pankh-card mb-4">
    <div class="pankh-card__body py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="small text-secondary-ink">
            <i class="bi bi-chat-quote me-1 text-primary" aria-hidden="true"></i>
            <strong>Courses catalog page (<code>/courses</code>)</strong> — show or hide the before-footer testimonials section.
        </div>
        <form method="post" action="<?= url_to('admin.courses.catalog_testimonials') ?>" class="d-flex align-items-center gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="courses_show_testimonials" value="0">
            <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" role="switch" id="field-courses_show_testimonials"
                       name="courses_show_testimonials" value="1"
                       <?= ($catalogShowTestimonials ?? true) ? 'checked' : '' ?>
                       onchange="this.form.submit()">
                <label class="form-check-label small fw-medium" for="field-courses_show_testimonials">Show testimonials</label>
            </div>
        </form>
    </div>
</div>

<?php if ($counts['all'] === 0): ?>
    <div class="pankh-card">
        <div class="pankh-empty-state">
            <div class="pankh-empty-state__icon" aria-hidden="true"><i class="bi bi-journal-plus"></i></div>
            <h2 class="pankh-empty-state__title">Create your first course</h2>
            <p class="pankh-empty-state__text mb-3">Add a title and pricing, then build the curriculum with sections and lessons.</p>
            <?= $newButton ?>
        </div>
    </div>
<?php else: ?>
    <div class="pankh-card mb-4">
        <div class="pankh-card__body d-flex flex-column flex-lg-row gap-3 align-items-lg-center justify-content-between">
            <ul class="nav nav-pills pankh-filter-pills gap-1" aria-label="Filter by status">
                <?php foreach ($filters as $value => $label): ?>
                    <li class="nav-item">
                        <a href="<?= esc($filterUrl($value), 'attr') ?>" class="nav-link<?= $status === $value ? ' active' : '' ?>"<?= $status === $value ? ' aria-current="page"' : '' ?>>
                            <?= esc($label) ?> <span class="pankh-count"><?= esc(number_format($counts[$value === '' ? 'all' : $value])) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <form method="get" action="<?= url_to('admin.courses') ?>" class="d-flex gap-2" role="search">
                <?php if ($status !== ''): ?>
                    <input type="hidden" name="status" value="<?= esc($status, 'attr') ?>">
                <?php endif; ?>
                <label for="course-search" class="visually-hidden">Search courses</label>
                <input type="search" id="course-search" name="q" maxlength="100" value="<?= esc($search, 'attr') ?>"
                       class="form-control" placeholder="Search title or slug">
                <button type="submit" class="btn btn-outline-secondary" aria-label="Search"><i class="bi bi-search" aria-hidden="true"></i></button>
            </form>
        </div>
    </div>

    <?php if ($courses === []): ?>
        <?= view('partials/empty_state', [
            'icon'  => 'bi-search',
            'title' => 'No matching courses',
            'text'  => 'Try a different search term or status filter.',
        ], ['saveData' => false]) ?>
    <?php else: ?>
        <div class="pankh-card">
            <div class="table-responsive">
                <table class="table pankh-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Course</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-end">Price</th>
                            <th scope="col" class="text-end">Lessons</th>
                            <th scope="col" class="text-end">Enrollments</th>
                            <th scope="col" class="text-nowrap">Updated</th>
                            <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($courses as $index => $row): ?>
                            <?php
                            $thumb    = course_thumbnail_url($row['thumbnail']);
                            $position = ($pageOffset ?? 0) + $index;
                            ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <?php if ($thumb !== null): ?>
                                            <img src="<?= esc($thumb, 'attr') ?>" alt="" class="pankh-thumb-sm" loading="lazy">
                                        <?php else: ?>
                                            <span class="pankh-thumb-sm pankh-thumb-sm--empty" aria-hidden="true"><i class="bi bi-image"></i></span>
                                        <?php endif; ?>
                                        <div class="min-w-0">
                                            <a href="<?= url_to('admin.courses.edit', (int) $row['id']) ?>" class="fw-medium text-dark text-decoration-none"><?= esc($row['title']) ?></a>
                                            <div class="small text-muted-ink font-monospace text-truncate"><?= esc($row['slug']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><?= status_badge($row['status']) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($row['access_type'] === 'free'): ?>
                                        <span class="text-muted-ink">Free</span>
                                    <?php elseif ($row['access_type'] === 'external'): ?>
                                        <?php if ((float) ($row['price'] ?? 0) > 0): ?>
                                            <?php if ($row['sale_price'] !== null && $row['sale_price'] !== ''): ?>
                                                <div><?= esc(format_money($row['sale_price'], $defaultCurrency)) ?></div>
                                                <div class="small text-muted-ink text-decoration-line-through"><?= esc(format_money($row['price'], $defaultCurrency)) ?></div>
                                            <?php else: ?>
                                                <div><?= esc(format_money($row['price'], $defaultCurrency)) ?></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <span class="badge rounded-pill text-bg-light border text-secondary fw-medium"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>External</span>
                                    <?php elseif ($row['sale_price'] !== null && $row['sale_price'] !== ''): ?>
                                        <div><?= esc(format_money($row['sale_price'], $defaultCurrency)) ?></div>
                                        <div class="small text-muted-ink text-decoration-line-through"><?= esc(format_money($row['price'], $defaultCurrency)) ?></div>
                                    <?php else: ?>
                                        <?= esc(format_money($row['price'], $defaultCurrency)) ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= esc(number_format((int) $row['lesson_count'])) ?></td>
                                <td class="text-end"><?= esc(number_format((int) $row['enrollment_count'])) ?></td>
                                <td class="small text-nowrap"><?= esc(format_datetime($row['updated_at'] ?? $row['created_at'], 'M j, Y')) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if (! empty($canReorder) && $counts['all'] > 1): ?>
                                        <?= view('admin/courses/_move_buttons', [
                                            'action'  => url_to('admin.courses.move', (int) $row['id']),
                                            'isFirst' => $position === 0,
                                            'isLast'  => $position >= ($counts['all'] - 1),
                                            'label'   => 'course',
                                        ], ['saveData' => false]) ?>
                                    <?php endif; ?>
                                    <a href="<?= url_to('admin.courses.edit', (int) $row['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Edit details">
                                        <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Edit <?= esc($row['title']) ?></span>
                                    </a>
                                    <a href="<?= url_to('admin.curriculum', (int) $row['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Curriculum">
                                        <i class="bi bi-list-nested" aria-hidden="true"></i><span class="visually-hidden">Curriculum for <?= esc($row['title']) ?></span>
                                    </a>
                                    <a href="<?= url_to('admin.courses.preview', (int) $row['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Preview">
                                        <i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Preview <?= esc($row['title']) ?></span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($pager->getPageCount() > 1): ?>
            <div class="mt-4"><?= $pager->only(['q', 'status'])->links('default', 'bootstrap') ?></div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
