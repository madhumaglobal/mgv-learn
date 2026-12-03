<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $tree          Top-level items, each with `children`
 * @var list<array<string, mixed>> $parentOptions Top-level items that can hold a dropdown
 * @var int|null                   $defaultParent
 * @var list<array<string, mixed>> $pageOptions
 * @var int                        $maxItems
 * @var int                        $maxChildren
 */
$pagesBySlug = [];
foreach ($pageOptions as $option) {
    $pagesBySlug[$option['slug']] = $option;
}

$describe = static function (array $item) use ($pagesBySlug): array {
    $target = (string) $item['target'];

    switch ($item['link_type']) {
        case 'route':
            $known = \App\Models\MenuItemModel::SYSTEM_ROUTES[$target][0] ?? null;

            return [$known !== null ? 'Built-in: ' . $known : 'Unknown page', $known === null ? 'This target no longer exists and the item is hidden.' : null];
        case 'page':
            $page = $pagesBySlug[$target] ?? null;

            if ($page === null) {
                return ['Page: ' . $target, 'This page was deleted, so the item is hidden.'];
            }

            return ['Page: ' . $page['title'], $page['status'] !== 'published' ? 'This page is a draft, so the item is hidden until it is published.' : null];
        case 'group':
            return ['Dropdown heading', empty($item['children']) ? 'It has no dropdown items yet, so it is hidden.' : null];
        default:
            return [$target, \App\Services\SiteNavigation::safeUrl($target) === null ? 'This link is not allowed, so the item is hidden.' : null];
    }
};

/**
 * One row of the menu list (a top-level item or a dropdown item).
 *
 * @param array<string, mixed> $item
 */
$renderRow = static function (array $item, bool $isFirst, bool $isLast, bool $isChild) use ($describe): string {
    [$summary, $warning] = $describe($item);

    return view('admin/navigation/_row', [
        'item'    => $item,
        'summary' => $summary,
        'warning' => $warning,
        'isFirst' => $isFirst,
        'isLast'  => $isLast,
        'isChild' => $isChild,
    ], ['saveData' => false]);
};
?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle], ['saveData' => false]) ?>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="pankh-card">
            <div class="pankh-card__header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-semibold mb-0">Header menu</h2>
                <span class="small text-muted-ink"><?= esc(count($tree)) ?> of <?= esc($maxItems) ?> main items</span>
            </div>
            <?php if ($tree === []): ?>
                <div class="pankh-card__body">
                    <p class="text-secondary-ink mb-0">The header menu is empty. Add your first link using the form.</p>
                </div>
            <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php $lastTop = count($tree) - 1; ?>
                    <?php foreach ($tree as $index => $item): ?>
                        <?= $renderRow($item, $index === 0, $index === $lastTop, false) ?>
                        <?php $lastChild = count($item['children']) - 1; ?>
                        <?php foreach ($item['children'] as $childIndex => $child): ?>
                            <?= $renderRow($child, $childIndex === 0, $childIndex === $lastChild, true) ?>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <p class="small text-muted-ink mt-3 mb-0">The account links (Sign in, Create account, Dashboard) are added automatically on the right side of the header.</p>
    </div>

    <div class="col-xl-5">
        <div class="pankh-card" id="add-menu-item">
            <div class="pankh-card__header"><h2 class="h6 fw-semibold mb-0">Add menu item</h2></div>
            <div class="pankh-card__body">
                <?php if (count($tree) >= $maxItems): ?>
                    <p class="small text-secondary-ink">The main menu is full (<?= (int) $maxItems ?> items). You can still add items inside an existing dropdown by choosing a position.</p>
                <?php endif; ?>
                <form method="post" action="<?= url_to('admin.navigation.create') ?>" novalidate>
                    <?= csrf_field() ?>
                    <?= view('admin/navigation/_fields', ['item' => null, 'pageOptions' => $pageOptions, 'parentOptions' => $parentOptions, 'hasChildren' => false, 'defaultParent' => $defaultParent, 'idPrefix' => 'add'], ['saveData' => false]) ?>
                    <div class="mt-4 text-end">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add to menu</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
