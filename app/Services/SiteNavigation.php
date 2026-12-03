<?php

namespace App\Services;

use App\Models\MenuItemModel;
use App\Models\PageModel;

/**
 * Resolves the admin-managed header menu and footer page links for public pages.
 *
 * Link targets are re-validated here at render time, so a bad row can never
 * produce an unsafe href (for example a javascript: URL).
 */
class SiteNavigation
{
    /**
     * @var list<array<string, mixed>>|null
     */
    private ?array $menu = null;

    /**
     * @var list<array{title: string, url: string, key: string}>|null
     */
    private ?array $footerPages = null;

    /**
     * Header menu in display order, two levels deep. Each item is
     * `{label, url|null, new_tab, key, children: list<{label, url, new_tab, key}>}`.
     * `url` is null for a dropdown heading without a link of its own.
     *
     * Items whose target no longer exists are skipped. A hidden item hides its dropdown,
     * and a dropdown that ends up with no usable items is left out (or, when the parent
     * has its own link, shown as a plain link).
     *
     * @return list<array{label: string, url: string|null, new_tab: bool, key: string, children: list<array{label: string, url: string, new_tab: bool, key: string}>}>
     */
    public function menu(): array
    {
        if ($this->menu !== null) {
            return $this->menu;
        }

        try {
            $rows = model(MenuItemModel::class)->where('is_visible', 1)->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
        } catch (\Throwable $e) {
            log_message('warning', 'Menu could not be loaded: {message}', ['message' => $e->getMessage()]);

            return $this->menu = $this->defaultMenu();
        }

        $pages    = $this->publishedPageSlugs($rows);
        $children = [];

        foreach ($rows as $row) {
            if (($row['parent_id'] ?? null) !== null) {
                $children[(int) $row['parent_id']][] = $row;
            }
        }

        $menu = [];

        foreach ($rows as $row) {
            if (($row['parent_id'] ?? null) !== null) {
                continue; // Shown inside its parent's dropdown (and skipped when the parent is hidden or gone).
            }

            $kids = [];

            foreach ($children[(int) $row['id']] ?? [] as $child) {
                $resolved = $this->resolve($child, $pages);

                if ($resolved !== null) {
                    $kids[] = $resolved;
                }
            }

            if ($row['link_type'] === MenuItemModel::TYPE_GROUP) {
                if ($kids !== [] && trim((string) $row['label']) !== '') {
                    $menu[] = $this->groupItem($row, $kids);
                }

                continue;
            }

            $resolved = $this->resolve($row, $pages);

            if ($resolved === null) {
                // The parent's own link is broken, but its dropdown still works.
                if ($kids !== [] && trim((string) $row['label']) !== '') {
                    $menu[] = $this->groupItem($row, $kids);
                }

                continue;
            }

            $resolved['children'] = $kids;
            $menu[]               = $resolved;
        }

        return $this->menu = $menu;
    }

    /**
     * Published pages marked "show in footer".
     *
     * @return list<array{title: string, url: string, key: string}>
     */
    public function footerPages(): array
    {
        if ($this->footerPages !== null) {
            return $this->footerPages;
        }

        try {
            $rows = model(PageModel::class)->footerPages();
        } catch (\Throwable $e) {
            return $this->footerPages = [];
        }

        $links = [];

        foreach ($rows as $row) {
            $links[] = [
                'title' => (string) $row['title'],
                'url'   => url_to('web.page', (string) $row['slug']),
                'key'   => 'page:' . $row['slug'],
            ];
        }

        return $this->footerPages = $links;
    }

    /**
     * Returns a safe href for an admin-entered custom link, or null when it is not allowed.
     * Accepts http(s) URLs, site paths starting with a single "/", mailto: and tel: links.
     */
    public static function safeUrl(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || strlen($url) > 255 || preg_match('/[\x00-\x20\x7f<>"\']/', $url) === 1) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') || str_contains($url, '\\') ? null : $url;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
        }

        if (preg_match('/^mailto:(.+)$/i', $url, $m) === 1) {
            return filter_var($m[1], FILTER_VALIDATE_EMAIL) !== false ? $url : null;
        }

        if (preg_match('/^tel:\+?[0-9()\-.]{3,30}$/i', $url) === 1) {
            return $url;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, true>  $pages Published page slugs
     *
     * @return array{label: string, url: string, new_tab: bool, key: string}|null
     */
    private function resolve(array $row, array $pages): ?array
    {
        $label   = trim((string) $row['label']);
        $target  = (string) $row['target'];
        $newTab  = (int) $row['open_new_tab'] === 1;

        if ($label === '') {
            return null;
        }

        switch ($row['link_type']) {
            case MenuItemModel::TYPE_ROUTE:
                if (! isset(MenuItemModel::SYSTEM_ROUTES[$target])) {
                    return null;
                }

                return [
                    'label'   => $label,
                    'url'     => url_to($target),
                    'new_tab' => $newTab,
                    'key'     => MenuItemModel::SYSTEM_ROUTES[$target][1],
                ];

            case MenuItemModel::TYPE_PAGE:
                if (! isset($pages[$target])) {
                    return null;
                }

                return [
                    'label'   => $label,
                    'url'     => url_to('web.page', $target),
                    'new_tab' => $newTab,
                    'key'     => 'page:' . $target,
                ];

            case MenuItemModel::TYPE_CUSTOM:
                $url = self::safeUrl($target);

                if ($url === null) {
                    return null;
                }

                return [
                    'label'   => $label,
                    'url'     => str_starts_with($url, '/') ? site_url(ltrim($url, '/')) : $url,
                    'new_tab' => $newTab,
                    'key'     => 'custom:' . $row['id'],
                ];
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, true>
     */
    private function publishedPageSlugs(array $rows): array
    {
        $slugs = [];

        foreach ($rows as $row) {
            if ($row['link_type'] === MenuItemModel::TYPE_PAGE) {
                $slugs[] = (string) $row['target'];
            }
        }

        if ($slugs === []) {
            return [];
        }

        $found = model(PageModel::class)
            ->select('slug')
            ->where('status', PageModel::STATUS_PUBLISHED)
            ->whereIn('slug', array_unique($slugs))
            ->findAll();

        return array_fill_keys(array_column($found, 'slug'), true);
    }

    /**
     * @param array<string, mixed>                                                          $row
     * @param list<array{label: string, url: string, new_tab: bool, key: string}> $kids
     *
     * @return array{label: string, url: null, new_tab: bool, key: string, children: list<array{label: string, url: string, new_tab: bool, key: string}>}
     */
    private function groupItem(array $row, array $kids): array
    {
        return [
            'label'    => trim((string) $row['label']),
            'url'      => null,
            'new_tab'  => false,
            'key'      => 'group:' . $row['id'],
            'children' => $kids,
        ];
    }

    /**
     * Used when the menu table is unavailable (for example before the migration has run).
     *
     * @return list<array<string, mixed>>
     */
    private function defaultMenu(): array
    {
        $menu = [];

        foreach (MenuItemModel::SYSTEM_ROUTES as $route => [$label, $key]) {
            $menu[] = ['label' => $label, 'url' => url_to($route), 'new_tab' => false, 'key' => $key, 'children' => []];
        }

        return $menu;
    }
}
