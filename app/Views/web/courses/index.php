<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $courses
 * @var \CodeIgniter\Pager\Pager    $pager
 * @var string                     $search
 * @var string                     $access 'free', 'paid', or '' for all
 * @var string                     $sort
 */
$filterUrl = static function (array $changes) use ($search, $access, $sort): string {
    $query = array_filter(array_merge(['q' => $search, 'access' => $access, 'sort' => $sort === 'order' ? '' : $sort], $changes), static fn ($v): bool => $v !== '');

    return url_to('web.courses') . ($query !== [] ? '?' . http_build_query($query) : '');
};
$sorts = ['order' => 'Featured order', 'newest' => 'Newest', 'title' => 'Title A–Z', 'price_low' => 'Price: low to high', 'price_high' => 'Price: high to low'];
$total = $pager->getTotal();
?>
<section class="pankh-page-hero">
    <div class="container">
        <h1 class="h2 fw-bold mb-2">Courses</h1>
        <p class="text-secondary-ink mb-4">Find a course, try a free preview lesson, and enroll when you are ready.</p>

        <form method="get" action="<?= url_to('web.courses') ?>" class="pankh-catalog-search" role="search">
            <?php if ($access !== ''): ?><input type="hidden" name="access" value="<?= esc($access, 'attr') ?>"><?php endif; ?>
            <?php if ($sort !== 'order'): ?><input type="hidden" name="sort" value="<?= esc($sort, 'attr') ?>"><?php endif; ?>
            <label for="catalog-q" class="visually-hidden">Search courses</label>
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" id="catalog-q" name="q" value="<?= esc($search, 'attr') ?>" maxlength="100" placeholder="Search courses" class="form-control form-control-lg">
            <button type="submit" class="btn btn-primary">Search</button>
        </form>
    </div>
</section>

<section class="py-4 py-lg-5">
    <div class="container">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
            <ul class="nav pankh-filter-pills gap-1" aria-label="Filter by price">
                <?php foreach (['' => 'All courses', 'free' => 'Free', 'paid' => 'Paid'] as $value => $label): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $access === $value ? ' active' : '' ?>" href="<?= esc($filterUrl(['access' => $value]), 'attr') ?>"<?= $access === $value ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <form method="get" action="<?= url_to('web.courses') ?>" class="d-flex align-items-center gap-2" x-data>
                <?php if ($search !== ''): ?><input type="hidden" name="q" value="<?= esc($search, 'attr') ?>"><?php endif; ?>
                <?php if ($access !== ''): ?><input type="hidden" name="access" value="<?= esc($access, 'attr') ?>"><?php endif; ?>
                <label for="catalog-sort" class="small text-secondary-ink text-nowrap">Sort by</label>
                <select id="catalog-sort" name="sort" class="form-select form-select-sm" @change="$el.form.submit()">
                    <?php foreach ($sorts as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $sort === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Apply</button></noscript>
            </form>
        </div>

        <?php if ($courses === []): ?>
            <?= view('partials/empty_state', $search !== '' || $access !== '' ? [
                'icon'  => 'bi-search',
                'title' => 'No courses match your search',
                'text'  => 'Try different keywords or clear the filters.',
            ] : [
                'icon'  => 'bi-journal-bookmark',
                'title' => 'No courses published yet',
                'text'  => 'New courses will appear here as soon as they are published.',
            ]) ?>
            <?php if ($search !== '' || $access !== ''): ?>
                <p class="text-center mt-3"><a href="<?= url_to('web.courses') ?>">Clear search and filters</a></p>
            <?php endif; ?>
        <?php else: ?>
            <p class="small text-secondary-ink mb-3" aria-live="polite">
                <?= esc(count_label($total, 'course')) ?><?= $search !== '' ? ' matching “' . esc($search) . '”' : '' ?>
            </p>
            <div class="row g-4">
                <?php foreach ($courses as $course): ?>
                    <div class="col-sm-6 col-lg-4"><?= view('partials/course_card', ['course' => $course]) ?></div>
                <?php endforeach; ?>
            </div>

            <?php if ($pager->getPageCount() > 1): ?>
                <div class="mt-5 d-flex justify-content-center"><?= $pager->links('default', 'bootstrap') ?></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
<?= $this->endSection() ?>
