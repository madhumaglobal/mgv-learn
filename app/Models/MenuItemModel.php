<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Items of the public header navigation, ordered by `sort_order`.
 *
 * The menu has two levels: top-level items (`parent_id` NULL) and, under a
 * top-level item, its dropdown items. Order is kept per group of siblings.
 */
class MenuItemModel extends Model
{
    public const TYPE_ROUTE  = 'route';
    public const TYPE_PAGE   = 'page';
    public const TYPE_CUSTOM = 'custom';

    /** A dropdown heading without a link of its own (top level only). */
    public const TYPE_GROUP = 'group';

    public const TYPES = [self::TYPE_ROUTE, self::TYPE_PAGE, self::TYPE_CUSTOM, self::TYPE_GROUP];

    /**
     * Built-in pages a menu item may point to: route name => [label, activeNav key].
     */
    public const SYSTEM_ROUTES = [
        'web.home'         => ['Home', 'home'],
        'web.courses'      => ['Courses', 'courses'],
        'web.testimonials' => ['Testimonials', 'testimonials'],
        'web.blog'         => ['Blog', 'blog'],
        'web.about'        => ['About', 'about'],
        'web.contact'      => ['Contact', 'contact'],
    ];

    /** Maximum top-level items in the header. */
    public const MAX_ITEMS = 15;

    /** Maximum items inside one dropdown. */
    public const MAX_CHILDREN = 12;

    protected $table            = 'menu_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'parent_id',
        'label',
        'link_type',
        'target',
        'open_new_tab',
        'is_visible',
        'sort_order',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Every item, flat: top-level items first in order, each followed by its dropdown items.
     *
     * @return list<array<string, mixed>>
     */
    public function ordered(): array
    {
        $flat = [];

        foreach ($this->tree() as $item) {
            $children = $item['children'];
            unset($item['children']);
            $flat[] = $item;

            foreach ($children as $child) {
                $flat[] = $child;
            }
        }

        return $flat;
    }

    /**
     * Top-level items in order, each with a `children` list.
     * Rows whose parent no longer exists are treated as top-level so they stay editable.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        $rows    = $this->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
        $topIds  = [];

        foreach ($rows as $row) {
            if ($row['parent_id'] === null) {
                $topIds[(int) $row['id']] = true;
            }
        }

        $top  = [];
        $kids = [];

        foreach ($rows as $row) {
            $parent = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;

            if ($parent !== null && isset($topIds[$parent])) {
                $kids[$parent][] = $row;
            } else {
                $row['parent_id'] = null;
                $top[]            = $row;
            }
        }

        foreach ($top as $index => $row) {
            $top[$index]['children'] = $kids[(int) $row['id']] ?? [];
        }

        return $top;
    }

    /**
     * Top-level items that can receive dropdown items.
     *
     * @return list<array<string, mixed>>
     */
    public function parentCandidates(): array
    {
        return array_map(static function (array $item): array {
            unset($item['children']);

            return $item;
        }, $this->tree());
    }

    public function countTopLevel(): int
    {
        return $this->where('parent_id', null)->countAllResults();
    }

    public function countChildren(int $parentId): int
    {
        return $this->where('parent_id', $parentId)->countAllResults();
    }

    public function nextSortOrder(): int
    {
        $row = $this->selectMax('sort_order', 'max_order')->first();

        return (int) ($row['max_order'] ?? 0) + 1;
    }

    /**
     * Swaps an item with its neighbour among items that share its parent.
     * Returns false when it is already at that end.
     */
    public function move(int $id, string $direction): bool
    {
        $item = $this->find($id);

        if ($item === null) {
            return false;
        }

        $builder = $this->builder()->select('id')->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC');

        if ($item['parent_id'] === null) {
            $builder->where('parent_id', null);
        } else {
            $builder->where('parent_id', (int) $item['parent_id']);
        }

        $ids   = array_map(static fn (array $row): int => (int) $row['id'], $builder->get()->getResultArray());
        $index = array_search($id, $ids, true);

        if ($index === false) {
            return false;
        }

        $swap = $direction === 'up' ? $index - 1 : $index + 1;

        if (! isset($ids[$swap])) {
            return false;
        }

        [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];

        $this->db->transStart();

        // Re-number the siblings so equal sort_order values can never leave items unordered.
        foreach ($ids as $position => $itemId) {
            $this->db->table($this->table)->where('id', $itemId)->update(['sort_order' => $position + 1]);
        }

        $this->db->transComplete();

        return $this->db->transStatus() !== false;
    }

    /**
     * Removes an item together with the dropdown items under it.
     */
    public function deleteWithChildren(int $id): void
    {
        $this->db->transStart();
        $this->db->table($this->table)->where('parent_id', $id)->delete();
        $this->db->table($this->table)->where('id', $id)->delete();
        $this->db->transComplete();
    }
}
