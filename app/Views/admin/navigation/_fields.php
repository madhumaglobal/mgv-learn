<?php
/**
 * Shared fields for adding / editing a header menu item.
 *
 * @var array<string, mixed>|null  $item        Null when adding
 * @var list<array<string, mixed>> $pageOptions Custom pages
 * @var list<array<string, mixed>> $parentOptions Top-level items that can hold a dropdown
 * @var bool                       $hasChildren   The edited item already has dropdown items
 * @var int|null                   $defaultParent Pre-selected parent when adding
 * @var string                     $idPrefix    Unique prefix for element IDs
 */
$item          = $item ?? null;
$parentOptions = $parentOptions ?? [];
$hasChildren   = ! empty($hasChildren);
$defaultParent = $defaultParent ?? null;
$type   = (string) old('link_type', (string) ($item['link_type'] ?? 'route'), false);
$type   = in_array($type, \App\Models\MenuItemModel::TYPES, true) ? $type : 'route';
$parent = (string) old('parent_id', (string) ($item['parent_id'] ?? $defaultParent ?? ''), false);
$stored = (string) ($item['target'] ?? '');
$route  = (string) old('route_target', $type === 'route' ? $stored : '', false);
$page   = (string) old('page_target', $type === 'page' ? $stored : '', false);
$custom = (string) old('custom_target', $type === 'custom' ? $stored : '', false);
$label  = (string) old('label', (string) ($item['label'] ?? ''), false);
$hasOld = old('label', null, false) !== null;
$newTab = $hasOld ? (string) old('open_new_tab', '0', false) === '1' : (int) ($item['open_new_tab'] ?? 0) === 1;
$visible = $hasOld ? (string) old('is_visible', '0', false) === '1' : (int) ($item['is_visible'] ?? 1) === 1;
$p = $idPrefix;
?>
<div x-data="{ type: '<?= esc($type, 'js') ?>', parent: '<?= esc($hasChildren ? '' : $parent, 'js') ?>' }">
    <div class="row g-3">
        <div class="col-12">
            <label for="<?= $p ?>-parent" class="form-label fw-medium">Position</label>
            <select id="<?= $p ?>-parent" name="parent_id" x-model="parent" class="form-select<?= invalid_class('parent_id') ?>"<?= $hasChildren ? ' disabled' : '' ?>>
                <option value="">Main menu (top level)</option>
                <?php foreach ($parentOptions as $option): ?>
                    <option value="<?= (int) $option['id'] ?>"<?= $parent === (string) $option['id'] && ! $hasChildren ? ' selected' : '' ?>>In dropdown of: <?= esc($option['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($hasChildren): ?>
                <div class="form-text">This item has its own dropdown items, so it stays in the main menu.</div>
            <?php else: ?>
                <div class="form-text">Pick a main-menu item to show this link inside its dropdown. Dropdowns go one level deep.</div>
            <?php endif; ?>
            <?= field_error('parent_id') ?>
        </div>

        <div class="col-md-6">
            <label for="<?= $p ?>-label" class="form-label fw-medium">Label</label>
            <input type="text" id="<?= $p ?>-label" name="label" maxlength="40" required
                   value="<?= esc($label, 'attr') ?>" class="form-control<?= invalid_class('label') ?>">
            <?= field_error('label') ?>
        </div>

        <div class="col-md-6">
            <label for="<?= $p ?>-type" class="form-label fw-medium">Links to</label>
            <select id="<?= $p ?>-type" name="link_type" class="form-select<?= invalid_class('link_type') ?>" x-model="type">
                <option value="route">A built-in page</option>
                <option value="page">One of my pages</option>
                <option value="custom">A custom link</option>
                <option value="group" :disabled="parent !== ''">A dropdown heading (no link)</option>
            </select>
            <?= field_error('link_type') ?>
        </div>

        <div class="col-12" x-show="type === 'group'"<?= $type !== 'group' ? ' x-cloak' : '' ?>>
            <div class="form-text mt-0">A heading only opens its dropdown; it has no page of its own. Add items to it with <em>Add sub-item</em> below, or by choosing it under <em>Position</em>.</div>
        </div>

        <div class="col-12" x-show="type === 'route'"<?= $type !== 'route' ? ' x-cloak' : '' ?>>
            <label for="<?= $p ?>-route" class="form-label fw-medium">Built-in page</label>
            <select id="<?= $p ?>-route" name="route_target" class="form-select<?= invalid_class('route_target') ?>" :disabled="type !== 'route'">
                <?php foreach (\App\Models\MenuItemModel::SYSTEM_ROUTES as $name => [$routeLabel]): ?>
                    <option value="<?= esc($name, 'attr') ?>"<?= $route === $name ? ' selected' : '' ?>><?= esc($routeLabel) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error('route_target') ?>
        </div>

        <div class="col-12" x-show="type === 'page'"<?= $type !== 'page' ? ' x-cloak' : '' ?>>
            <label for="<?= $p ?>-page" class="form-label fw-medium">Page</label>
            <?php if ($pageOptions === []): ?>
                <div class="form-text">You have no custom pages yet. <a href="<?= url_to('admin.pages.new') ?>">Create a page</a> first.</div>
            <?php else: ?>
                <select id="<?= $p ?>-page" name="page_target" class="form-select<?= invalid_class('page_target') ?>" :disabled="type !== 'page'">
                    <option value="">Choose a page…</option>
                    <?php foreach ($pageOptions as $option): ?>
                        <option value="<?= esc($option['slug'], 'attr') ?>"<?= $page === $option['slug'] ? ' selected' : '' ?>>
                            <?= esc($option['title']) ?><?= $option['status'] !== 'published' ? ' (draft — hidden until published)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <?= field_error('page_target') ?>
        </div>

        <div class="col-12" x-show="type === 'custom'"<?= $type !== 'custom' ? ' x-cloak' : '' ?>>
            <label for="<?= $p ?>-custom" class="form-label fw-medium">Link address</label>
            <input type="text" id="<?= $p ?>-custom" name="custom_target" maxlength="255" spellcheck="false" autocomplete="off"
                   placeholder="https://example.com or /courses" :disabled="type !== 'custom'"
                   value="<?= esc($custom, 'attr') ?>" class="form-control<?= invalid_class('custom_target') ?>">
            <div class="form-text">A full https:// address, a path on this site such as <code>/courses</code>, <code>mailto:</code> or <code>tel:</code>.</div>
            <?= field_error('custom_target') ?>
        </div>

        <div class="col-12 d-flex flex-wrap gap-4">
            <input type="hidden" name="open_new_tab" value="0">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="<?= $p ?>-newtab" name="open_new_tab" value="1"<?= $newTab ? ' checked' : '' ?>>
                <label class="form-check-label" for="<?= $p ?>-newtab">Open in a new tab</label>
            </div>
            <input type="hidden" name="is_visible" value="0">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="<?= $p ?>-visible" name="is_visible" value="1"<?= $visible ? ' checked' : '' ?>>
                <label class="form-check-label" for="<?= $p ?>-visible">Visible in the menu</label>
            </div>
        </div>
    </div>
</div>
