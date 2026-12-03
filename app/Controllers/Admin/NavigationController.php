<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\MenuItemModel;
use App\Models\PageModel;
use App\Services\SiteNavigation;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Admin → Navigation: manage the public header menu.
 */
class NavigationController extends BaseController
{
    public function index(): string
    {
        $pages = model(PageModel::class);
        $menu  = model(MenuItemModel::class);

        return $this->render('admin/navigation/index', [
            'pageTitle'    => 'Navigation',
            'pageSubtitle' => 'Choose the links shown in the website header, their order, and dropdown sub-menus.',
            'activeNav'    => 'navigation',
            'tree'         => $menu->tree(),
            'parentOptions' => $menu->parentCandidates(),
            'defaultParent' => $this->requestedParent($menu),
            'pageOptions'  => $pages->orderBy('title', 'ASC')->findAll(),
            'maxItems'     => MenuItemModel::MAX_ITEMS,
            'maxChildren'  => MenuItemModel::MAX_CHILDREN,
        ]);
    }

    public function create(): RedirectResponse
    {
        $formUrl = url_to('admin.navigation');
        $menu    = model(MenuItemModel::class);

        $input  = $this->menuInput();
        $errors = $this->validateMenuItem($input, null);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $parentId = $input['row']['parent_id'];

        if ($parentId === null && $menu->countTopLevel() >= MenuItemModel::MAX_ITEMS) {
            return $this->redirectWithInput($formUrl, [], 'The header can have at most ' . MenuItemModel::MAX_ITEMS . ' top-level items. Remove one before adding another.');
        }

        if ($parentId !== null && $menu->countChildren($parentId) >= MenuItemModel::MAX_CHILDREN) {
            return $this->redirectWithInput($formUrl, [], 'A dropdown can have at most ' . MenuItemModel::MAX_CHILDREN . ' items.');
        }

        try {
            $menu->insert($input['row'] + ['sort_order' => $menu->nextSortOrder()]);
        } catch (Throwable $e) {
            log_message('error', 'Creating menu item failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The menu item could not be saved. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Menu item added.');
    }

    public function edit(int $id): string
    {
        $item = $this->findItem($id);
        $menu = model(MenuItemModel::class);

        return $this->render('admin/navigation/form', [
            'pageTitle'    => 'Edit menu item',
            'pageSubtitle' => (string) $item['label'],
            'activeNav'    => 'navigation',
            'item'         => $item,
            'parentOptions' => array_values(array_filter($menu->parentCandidates(), static fn (array $row): bool => (int) $row['id'] !== $id)),
            'hasChildren'  => $menu->countChildren($id) > 0,
            'defaultParent' => null,
            'pageOptions'  => model(PageModel::class)->orderBy('title', 'ASC')->findAll(),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $item = $this->findItem($id);

        $formUrl = url_to('admin.navigation.edit', $id);
        $input   = $this->menuInput();
        $errors  = $this->validateMenuItem($input, $id);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $menu      = model(MenuItemModel::class);
        $row       = $input['row'];
        $oldParent = $item['parent_id'] !== null ? (int) $item['parent_id'] : null;

        // Moving to another dropdown (or to the top level) places the item last there.
        if ($row['parent_id'] !== $oldParent) {
            if ($row['parent_id'] === null && $menu->countTopLevel() >= MenuItemModel::MAX_ITEMS) {
                return $this->redirectWithInput($formUrl, [], 'The header can have at most ' . MenuItemModel::MAX_ITEMS . ' top-level items.');
            }

            if ($row['parent_id'] !== null && $menu->countChildren($row['parent_id']) >= MenuItemModel::MAX_CHILDREN) {
                return $this->redirectWithInput($formUrl, [], 'A dropdown can have at most ' . MenuItemModel::MAX_CHILDREN . ' items.');
            }

            $row['sort_order'] = $menu->nextSortOrder();
        }

        try {
            $menu->update($id, $row);
        } catch (Throwable $e) {
            log_message('error', 'Updating menu item {id} failed: {message}', ['id' => $id, 'message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The menu item could not be saved. Please try again.');
        }

        return redirect()->to(url_to('admin.navigation'))->with('success', 'Menu item saved.');
    }

    public function move(int $id): RedirectResponse
    {
        $this->findItem($id);

        $direction = $this->request->getPost('direction');
        $direction = is_string($direction) && in_array($direction, ['up', 'down'], true) ? $direction : '';

        if ($direction === '') {
            return redirect()->to(url_to('admin.navigation'))->with('error', 'Choose a valid direction.');
        }

        try {
            $moved = model(MenuItemModel::class)->move($id, $direction);
        } catch (Throwable $e) {
            log_message('error', 'Moving menu item {id} failed: {message}', ['id' => $id, 'message' => $e->getMessage()]);

            return redirect()->to(url_to('admin.navigation'))->with('error', 'The menu item could not be moved. Please try again.');
        }

        return $moved
            ? redirect()->to(url_to('admin.navigation'))->with('success', 'Menu order updated.')
            : redirect()->to(url_to('admin.navigation'))->with('info', 'The item is already at that end of the menu.');
    }

    public function delete(int $id): RedirectResponse
    {
        $item  = $this->findItem($id);
        $menu  = model(MenuItemModel::class);
        $count = $menu->countChildren($id);

        $menu->deleteWithChildren($id);

        return redirect()->to(url_to('admin.navigation'))
            ->with('success', $count > 0
                ? sprintf('Menu item “%s” and its %d dropdown item(s) were removed.', $item['label'], $count)
                : sprintf('Menu item “%s” was removed.', $item['label']));
    }

    /**
     * @return array<string, mixed>
     */
    private function findItem(int $id): array
    {
        $item = model(MenuItemModel::class)->find($id);

        if ($item === null) {
            throw PageNotFoundException::forPageNotFound('Menu item not found.');
        }

        return $item;
    }

    /**
     * @return array{row: array<string, mixed>, targetField: string}
     */
    private function menuInput(): array
    {
        $string = function (string $key): string {
            $value = $this->request->getPost($key);

            return is_string($value) ? trim($value) : '';
        };

        $type        = $string('link_type');
        $parent      = $string('parent_id');
        $targetField = match ($type) {
            MenuItemModel::TYPE_ROUTE  => 'route_target',
            MenuItemModel::TYPE_PAGE   => 'page_target',
            MenuItemModel::TYPE_CUSTOM => 'custom_target',
            MenuItemModel::TYPE_GROUP  => '',
            default                    => 'route_target',
        };

        return [
            'row' => [
                'parent_id'    => ctype_digit($parent) && $parent !== '0' ? (int) $parent : null,
                'label'        => $string('label'),
                'link_type'    => $type,
                'target'       => $targetField === '' ? '' : $string($targetField),
                'open_new_tab' => $string('open_new_tab') === '1' ? 1 : 0,
                'is_visible'   => $string('is_visible') === '1' ? 1 : 0,
            ],
            'targetField' => $targetField,
        ];
    }

    /**
     * @param array{row: array<string, mixed>, targetField: string} $input
     *
     * @return array<string, string>
     */
    private function validateMenuItem(array $input, ?int $id): array
    {
        $row   = $input['row'];
        $rules = [
            'label'     => ['label' => 'Label', 'rules' => 'required|string|min_length[1]|max_length[40]|regex_match[/^[^\r\n]*$/]'],
            'link_type' => ['label' => 'Link type', 'rules' => 'required|in_list[' . implode(',', MenuItemModel::TYPES) . ']'],
        ];

        $errors = $this->validateData($row, $rules) ? [] : $this->validator->getErrors();

        if (isset($errors['link_type'])) {
            return $errors;
        }

        $field  = $input['targetField'];
        $target = (string) $row['target'];

        $parentError = $this->validateParent($row, $id);

        if ($parentError !== null) {
            $errors['parent_id'] = $parentError;
        }

        switch ($row['link_type']) {
            case MenuItemModel::TYPE_GROUP:
                if ($row['parent_id'] !== null) {
                    $errors['parent_id'] = 'A dropdown heading without a link can only be a top-level item.';
                }
                break;

            case MenuItemModel::TYPE_ROUTE:
                if (! isset(MenuItemModel::SYSTEM_ROUTES[$target])) {
                    $errors[$field] = 'Choose one of the built-in pages.';
                }
                break;

            case MenuItemModel::TYPE_PAGE:
                if ($target === '' || model(PageModel::class)->where('slug', $target)->countAllResults() === 0) {
                    $errors[$field] = 'Choose one of your pages.';
                }
                break;

            case MenuItemModel::TYPE_CUSTOM:
                if (SiteNavigation::safeUrl($target) === null) {
                    $errors[$field] = 'Enter a full http(s):// address, a path such as /courses, a mailto: link, or a tel: link.';
                }
                break;
        }

        return $errors;
    }

    /**
     * Dropdowns are one level deep: the parent must be an existing top-level item,
     * and an item that already has dropdown items cannot itself be placed in one.
     *
     * @param array<string, mixed> $row
     */
    private function validateParent(array $row, ?int $id): ?string
    {
        $parentId = $row['parent_id'];

        if ($parentId === null) {
            return null;
        }

        $menu   = model(MenuItemModel::class);
        $parent = $menu->find($parentId);

        if ($parent === null || $parent['parent_id'] !== null) {
            return 'Choose one of the top-level menu items.';
        }

        if ($id !== null) {
            if ($parentId === $id) {
                return 'An item cannot be placed inside itself.';
            }

            if ($menu->countChildren($id) > 0) {
                return 'This item has its own dropdown items, so it cannot be placed inside another dropdown. Move or remove them first.';
            }
        }

        return null;
    }

    /**
     * The top-level item pre-selected by the "Add sub-item" button (?parent=ID).
     */
    private function requestedParent(MenuItemModel $menu): ?int
    {
        $parent = $this->request->getGet('parent');

        if (! is_string($parent) || ! ctype_digit($parent)) {
            return null;
        }

        $row = $menu->find((int) $parent);

        return $row !== null && $row['parent_id'] === null ? (int) $row['id'] : null;
    }
}
