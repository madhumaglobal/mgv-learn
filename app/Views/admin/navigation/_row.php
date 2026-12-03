<?php
/**
 * One row in the admin menu list.
 *
 * @var array<string, mixed> $item
 * @var string               $summary
 * @var string|null          $warning
 * @var bool                 $isFirst Already first among its siblings
 * @var bool                 $isLast
 * @var bool                 $isChild A dropdown item (second level)
 */
$childCount = $isChild ? 0 : count($item['children'] ?? []);
?>
<li class="list-group-item d-flex flex-wrap align-items-center gap-3 py-3<?= $isChild ? ' ps-5 bg-body-tertiary' : '' ?>">
    <div class="flex-grow-1 min-w-0">
        <div class="fw-medium">
            <?php if ($isChild): ?><i class="bi bi-arrow-return-right text-muted-ink me-1" aria-hidden="true"></i><?php endif; ?>
            <?= esc($item['label']) ?>
            <?php if ($childCount > 0 || $item['link_type'] === 'group'): ?>
                <span class="badge text-bg-light border ms-1"><i class="bi bi-chevron-down me-1" aria-hidden="true"></i>Dropdown · <?= (int) $childCount ?></span>
            <?php endif; ?>
            <?php if ((int) $item['is_visible'] !== 1): ?>
                <span class="badge text-bg-secondary ms-1">Hidden</span>
            <?php endif; ?>
            <?php if ((int) $item['open_new_tab'] === 1): ?>
                <i class="bi bi-box-arrow-up-right small text-muted-ink ms-1" title="Opens in a new tab" aria-label="Opens in a new tab"></i>
            <?php endif; ?>
        </div>
        <div class="small text-muted-ink text-truncate"><?= esc($summary) ?></div>
        <?php if ($warning !== null): ?>
            <div class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><?= esc($warning) ?></div>
        <?php endif; ?>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?= view('admin/courses/_move_buttons', [
            'action'  => url_to('admin.navigation.move', (int) $item['id']),
            'isFirst' => $isFirst,
            'isLast'  => $isLast,
            'label'   => 'menu item ' . $item['label'],
        ], ['saveData' => false]) ?>
        <?php if (! $isChild): ?>
            <a href="<?= esc(url_to('admin.navigation') . '?' . http_build_query(['parent' => (int) $item['id']]) . '#add-menu-item', 'attr') ?>" class="btn btn-sm btn-outline-secondary" title="Add sub-item">
                <i class="bi bi-node-plus" aria-hidden="true"></i><span class="visually-hidden">Add sub-item to <?= esc($item['label']) ?></span>
            </a>
        <?php endif; ?>
        <a href="<?= url_to('admin.navigation.edit', (int) $item['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Edit">
            <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Edit <?= esc($item['label']) ?></span>
        </a>
        <form method="post" action="<?= url_to('admin.navigation.delete', (int) $item['id']) ?>" onsubmit="return confirm('<?= $childCount > 0 ? 'Remove this menu item and its ' . $childCount . ' dropdown item(s)?' : 'Remove this menu item?' ?>');">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove">
                <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Remove <?= esc($item['label']) ?></span>
            </button>
        </form>
    </div>
</li>
