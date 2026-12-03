<?php

use App\Models\MenuItemModel;
use App\Models\PageModel;
use App\Models\UserModel;
use App\Services\SiteNavigation;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\FeatureTestCase;

/**
 * Admin-managed pages and header navigation.
 *
 * @internal
 */
final class SiteContentTest extends FeatureTestCase
{
    private array $admin;
    private array $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->createUser(['name' => 'Site Admin', 'email' => 'admin@content.test', 'role' => UserModel::ROLE_ADMIN]);
        $this->student = $this->createUser(['name' => 'Test Student', 'email' => 'student@content.test']);
    }

    public function testDefaultMenuMatchesTheOriginalHeaderLinks(): void
    {
        $this->withSession([]);
        $body = $this->get('/')->getBody();

        foreach (['Home', 'Courses', 'About', 'Contact'] as $label) {
            $this->assertStringContainsString('>' . $label . '</a>', $body);
        }
    }

    public function testAdminPublishesAPageAndItAppearsInMenuAndFooter(): void
    {
        $this->actingAs($this->admin)->post('/admin/pages', [
            'title'          => 'Privacy Policy',
            'slug'           => '',
            'content'        => "## Our promise\n\nWe respect your **privacy**.\n\n- No tracking\n- No spam\n\nRead the [terms](/p/terms).",
            'status'         => 'published',
            'show_in_footer' => '1',
        ])->assertSessionHas('success', 'Page saved.');

        $this->assertNotNull(model(PageModel::class)->where('slug', 'privacy-policy')->first());

        $this->actingAs($this->admin)->post('/admin/navigation', [
            'label'       => 'Privacy',
            'link_type'   => 'page',
            'page_target' => 'privacy-policy',
            'is_visible'  => '1',
        ])->assertSessionHas('success', 'Menu item added.');

        $this->withSession([]);
        $result = $this->get('/p/privacy-policy');
        $result->assertOK();

        $body = $result->getBody();
        $this->assertStringContainsString('<h2>Our promise</h2>', $body);
        $this->assertStringContainsString('<strong>privacy</strong>', $body);
        $this->assertStringContainsString('<li>No tracking</li>', $body);
        $this->assertStringContainsString('>Privacy</a>', $body);
        $this->assertStringContainsString('>Privacy Policy</a>', $body, 'Footer link is shown.');
    }

    public function testDraftPagesAreNotPublicAndDisappearFromTheMenu(): void
    {
        model(PageModel::class)->insert(['title' => 'Hidden', 'slug' => 'hidden', 'content' => 'Secret', 'status' => 'draft', 'show_in_footer' => 1]);
        model(MenuItemModel::class)->insert(['label' => 'HiddenLink', 'link_type' => 'page', 'target' => 'hidden', 'open_new_tab' => 0, 'is_visible' => 1, 'sort_order' => 9]);

        $this->withSession([]);
        $body = $this->get('/')->getBody();

        $this->assertStringNotContainsString('HiddenLink', $body);
        $this->assertStringNotContainsString('/p/hidden', $body);

        $this->expectException(PageNotFoundException::class);
        $this->get('/p/hidden');
    }

    public function testPageContentIsEscapedAndUnsafeLinksAreNotRendered(): void
    {
        helper('mgv');

        $raw  = format_page_content("<script>alert(1)</script>\n\n[bad](javascript:alert(1)) [good](https://example.com) [path](/courses) [proto](//evil.test)");
        $html = html_entity_decode($raw, ENT_QUOTES);

        $this->assertStringNotContainsString('<script>', $raw);
        $this->assertStringContainsString('&lt;script&gt;', $raw);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringContainsString('<a href="https://example.com" rel="noopener">good</a>', $html);
        $this->assertStringContainsString('/courses">path</a>', $html);
        $this->assertStringNotContainsString('href="//evil.test"', $html);

        $styled = format_page_content('A _quiet_ note and **loud** words in file_name_here.');
        $this->assertStringContainsString('<em>quiet</em>', $styled);
        $this->assertStringContainsString('<strong>loud</strong>', $styled);
        $this->assertStringNotContainsString('<em>', format_page_content('file_name_here'));
    }

    public function testSafeUrlAllowsOnlyExpectedSchemes(): void
    {
        $this->assertSame('https://example.com/a?b=1', SiteNavigation::safeUrl('https://example.com/a?b=1'));
        $this->assertSame('/courses', SiteNavigation::safeUrl('/courses'));
        $this->assertSame('mailto:hi@example.com', SiteNavigation::safeUrl('mailto:hi@example.com'));
        $this->assertSame('tel:+919876543210', SiteNavigation::safeUrl('tel:+919876543210'));
        $this->assertNull(SiteNavigation::safeUrl('javascript:alert(1)'));
        $this->assertNull(SiteNavigation::safeUrl('//evil.test'));
        $this->assertNull(SiteNavigation::safeUrl('data:text/html,hi'));
        $this->assertNull(SiteNavigation::safeUrl('https://exa mple.com'));
        $this->assertNull(SiteNavigation::safeUrl('mailto:not-an-email'));
    }

    public function testMenuItemsCanBeEditedReorderedHiddenAndDeleted(): void
    {
        $menu  = model(MenuItemModel::class);
        $items = $menu->ordered();
        $this->assertCount(4, $items);

        $contact = $items[3];

        $this->actingAs($this->admin)->post('/admin/navigation/' . $contact['id'] . '/move', ['direction' => 'up'])
            ->assertSessionHas('success', 'Menu order updated.');
        $this->assertSame('Contact', $menu->ordered()[2]['label']);

        $this->actingAs($this->admin)->post('/admin/navigation/' . $contact['id'], [
            'label'         => 'Get in touch',
            'link_type'     => 'custom',
            'custom_target' => 'https://example.com/help',
            'open_new_tab'  => '1',
            'is_visible'    => '1',
        ])->assertSessionHas('success', 'Menu item saved.');

        $this->withSession([]);
        $body = html_entity_decode($this->get('/')->getBody(), ENT_QUOTES);
        $this->assertStringContainsString('>Get in touch</a>', $body);
        $this->assertStringContainsString('href="https://example.com/help"', $body);
        $this->assertStringContainsString('target="_blank"', $body);

        $this->actingAs($this->admin)->post('/admin/navigation/' . $contact['id'], [
            'label'         => 'Get in touch',
            'link_type'     => 'custom',
            'custom_target' => 'https://example.com/help',
            'is_visible'    => '0',
        ])->assertSessionHas('success', 'Menu item saved.');

        $this->withSession([]);
        $this->assertStringNotContainsString('Get in touch', $this->get('/')->getBody());

        $this->actingAs($this->admin)->post('/admin/navigation/' . $contact['id'] . '/delete')
            ->assertSessionHas('success');
        $this->assertCount(3, $menu->ordered());
    }

    public function testMenuRejectsUnsafeLinksAndUnknownTargets(): void
    {
        $this->actingAs($this->admin)->post('/admin/navigation', [
            'label'         => 'Evil',
            'link_type'     => 'custom',
            'custom_target' => 'javascript:alert(1)',
        ])->assertRedirectTo(url_to('admin.navigation'));
        $this->assertArrayHasKey('custom_target', session('_ci_validation_errors') ?? []);

        $this->actingAs($this->admin)->post('/admin/navigation', [
            'label'       => 'Nothing',
            'link_type'   => 'page',
            'page_target' => 'does-not-exist',
        ])->assertRedirectTo(url_to('admin.navigation'));
        $this->assertArrayHasKey('page_target', session('_ci_validation_errors') ?? []);

        $this->assertCount(4, model(MenuItemModel::class)->ordered());
    }

    public function testPageSlugsMustBeUniqueAndNotReserved(): void
    {
        model(PageModel::class)->insert(['title' => 'FAQ', 'slug' => 'faq', 'content' => '', 'status' => 'published', 'show_in_footer' => 0]);

        $this->actingAs($this->admin)->post('/admin/pages', [
            'title'  => 'Another FAQ',
            'slug'   => 'faq',
            'status' => 'draft',
        ])->assertRedirectTo(url_to('admin.pages.new'));
        $this->assertArrayHasKey('slug', session('_ci_validation_errors') ?? []);

        $this->actingAs($this->admin)->post('/admin/pages', [
            'title'  => 'About us',
            'slug'   => 'about',
            'status' => 'draft',
        ])->assertRedirectTo(url_to('admin.pages.new'));
        $this->assertArrayHasKey('slug', session('_ci_validation_errors') ?? []);
    }

    public function testChangingASlugKeepsMenuLinksAndDeletingAPageRemovesThem(): void
    {
        $pages = model(PageModel::class);
        $id    = (int) $pages->insert(['title' => 'Terms', 'slug' => 'terms', 'content' => 'x', 'status' => 'published', 'show_in_footer' => 0], true);

        $this->actingAs($this->admin)->post('/admin/navigation', [
            'label'       => 'Terms',
            'link_type'   => 'page',
            'page_target' => 'terms',
            'is_visible'  => '1',
        ])->assertSessionHas('success');

        $this->actingAs($this->admin)->post('/admin/pages/' . $id, [
            'title'  => 'Terms',
            'slug'   => 'terms-of-use',
            'status' => 'published',
        ])->assertSessionHas('success', 'Page saved.');

        $link = model(MenuItemModel::class)->where('label', 'Terms')->first();
        $this->assertSame('terms-of-use', $link['target']);

        $this->actingAs($this->admin)->post('/admin/pages/' . $id . '/delete')->assertSessionHas('success');
        $this->assertNull(model(MenuItemModel::class)->where('label', 'Terms')->first());
    }

    // ------------------------------------------------------------------
    // Two-level (dropdown) navigation
    // ------------------------------------------------------------------

    public function testAdminBuildsADropdownAndItAppearsInTheHeader(): void
    {
        $groupId = $this->addMenuItem(['label' => 'Resources', 'link_type' => 'group']);

        $this->addMenuItem(['label' => 'Help centre', 'link_type' => 'custom', 'custom_target' => 'https://example.com/help', 'parent_id' => (string) $groupId]);
        $this->addMenuItem(['label' => 'Our courses', 'link_type' => 'route', 'route_target' => 'web.courses', 'parent_id' => (string) $groupId]);

        $tree = model(MenuItemModel::class)->tree();
        $this->assertSame('Resources', $tree[4]['label']);
        $this->assertCount(2, $tree[4]['children']);
        $this->assertSame(['Help centre', 'Our courses'], array_column($tree[4]['children'], 'label'));

        $this->withSession([]);
        $body = html_entity_decode($this->get('/')->getBody(), ENT_QUOTES);

        $this->assertStringContainsString('data-bs-toggle="dropdown"', $body);
        $this->assertMatchesRegularExpression('#<button[^>]*mgv-dropdown__toggle[^>]*>\s*<span>Resources</span>#', $body);
        $this->assertStringContainsString('class="dropdown-item" href="https://example.com/help"', $body);
        $this->assertStringContainsString('>Our courses</a>', $body);
        // The heading itself is not a link.
        $this->assertStringNotContainsString('>Resources</a>', $body);
    }

    public function testParentWithItsOwnLinkKeepsTheLinkAndGetsADropdown(): void
    {
        $courses = model(MenuItemModel::class)->where('label', 'Courses')->first();
        $this->addMenuItem(['label' => 'Free courses', 'link_type' => 'custom', 'custom_target' => '/courses?access=free', 'parent_id' => (string) $courses['id']]);

        $this->withSession([]);
        $body = html_entity_decode($this->get('/')->getBody(), ENT_QUOTES);

        $this->assertStringContainsString('mgv-dropdown--split', $body);
        $this->assertStringContainsString('>Courses</a>', $body);
        $this->assertStringContainsString('>Free courses</a>', $body);
        $this->assertStringContainsString('mgv-dropdown__caret', $body);
    }

    public function testActiveStateOfAChildHighlightsItsParent(): void
    {
        $group = $this->addMenuItem(['label' => 'More', 'link_type' => 'group']);
        $this->addMenuItem(['label' => 'About us', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $group]);

        $this->withSession([]);
        $body = $this->get('/about')->getBody();

        $this->assertMatchesRegularExpression('#<li class="nav-item dropdown mgv-dropdown is-active">\s*<button[^>]*>\s*<span>More</span>#', $body);
    }

    public function testDropdownsAreOnlyOneLevelDeepAndGroupsStayTopLevel(): void
    {
        $menu    = model(MenuItemModel::class);
        $groupId = $this->addMenuItem(['label' => 'Parent', 'link_type' => 'group']);
        $childId = $this->addMenuItem(['label' => 'Child', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $groupId]);

        // A third level is refused.
        $this->addMenuItem(['label' => 'Grandchild', 'link_type' => 'route', 'route_target' => 'web.contact', 'parent_id' => (string) $childId]);
        $this->assertArrayHasKey('parent_id', session('_ci_validation_errors') ?? []);
        $this->assertNull($menu->where('label', 'Grandchild')->first());

        // A heading cannot live inside a dropdown.
        $this->addMenuItem(['label' => 'Nested heading', 'link_type' => 'group', 'parent_id' => (string) $groupId]);
        $this->assertArrayHasKey('parent_id', session('_ci_validation_errors') ?? []);
        $this->assertNull($menu->where('label', 'Nested heading')->first());

        // An item that has dropdown items cannot be moved into another dropdown, or into itself.
        $other = $this->addMenuItem(['label' => 'Other', 'link_type' => 'group']);
        $this->actingAs($this->admin)->post('/admin/navigation/' . $groupId, [
            'label' => 'Parent', 'link_type' => 'group', 'parent_id' => (string) $other, 'is_visible' => '1',
        ]);
        $this->assertArrayHasKey('parent_id', session('_ci_validation_errors') ?? []);
        $this->assertNull($menu->find($groupId)['parent_id']);

        $this->actingAs($this->admin)->post('/admin/navigation/' . $other, [
            'label' => 'Other', 'link_type' => 'group', 'parent_id' => (string) $other, 'is_visible' => '1',
        ]);
        $this->assertArrayHasKey('parent_id', session('_ci_validation_errors') ?? []);

        // Unknown parents are refused.
        $this->addMenuItem(['label' => 'Lost', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => '99999']);
        $this->assertArrayHasKey('parent_id', session('_ci_validation_errors') ?? []);
    }

    public function testReorderingOnlyAffectsSiblings(): void
    {
        $menu = model(MenuItemModel::class);
        $a    = $this->addMenuItem(['label' => 'Group A', 'link_type' => 'group']);
        $b    = $this->addMenuItem(['label' => 'Group B', 'link_type' => 'group']);
        $a1   = $this->addMenuItem(['label' => 'A one', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $a]);
        $a2   = $this->addMenuItem(['label' => 'A two', 'link_type' => 'route', 'route_target' => 'web.contact', 'parent_id' => (string) $a]);
        $this->addMenuItem(['label' => 'B one', 'link_type' => 'route', 'route_target' => 'web.courses', 'parent_id' => (string) $b]);

        $this->actingAs($this->admin)->post('/admin/navigation/' . $a2 . '/move', ['direction' => 'up'])
            ->assertSessionHas('success', 'Menu order updated.');

        $children = array_column($menu->where('parent_id', $a)->orderBy('sort_order')->findAll(), 'label');
        $this->assertSame(['A two', 'A one'], $children);

        // The first child cannot move above its siblings into another group.
        $this->actingAs($this->admin)->post('/admin/navigation/' . $a2 . '/move', ['direction' => 'up'])
            ->assertSessionHas('info');

        // Top-level order is unaffected by child moves, and top-level moves skip the children.
        $this->actingAs($this->admin)->post('/admin/navigation/' . $b . '/move', ['direction' => 'up']);
        $topLabels = array_column($menu->tree(), 'label');
        $this->assertSame(['Home', 'Courses', 'About', 'Contact', 'Group B', 'Group A'], $topLabels);
        $this->assertSame($a1, (int) $menu->where('label', 'A one')->first()['id']);
    }

    public function testMovingAnItemBetweenDropdownsPlacesItLast(): void
    {
        $menu = model(MenuItemModel::class);
        $a    = $this->addMenuItem(['label' => 'Group A', 'link_type' => 'group']);
        $b    = $this->addMenuItem(['label' => 'Group B', 'link_type' => 'group']);
        $x    = $this->addMenuItem(['label' => 'X item', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $a]);
        $this->addMenuItem(['label' => 'B first', 'link_type' => 'route', 'route_target' => 'web.contact', 'parent_id' => (string) $b]);

        $this->actingAs($this->admin)->post('/admin/navigation/' . $x, [
            'label' => 'X item', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $b, 'is_visible' => '1',
        ])->assertSessionHas('success', 'Menu item saved.');

        $this->assertSame(['B first', 'X item'], array_column($menu->where('parent_id', $b)->orderBy('sort_order')->findAll(), 'label'));

        // Back to the main menu.
        $this->actingAs($this->admin)->post('/admin/navigation/' . $x, [
            'label' => 'X item', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => '', 'is_visible' => '1',
        ])->assertSessionHas('success');
        $this->assertNull($menu->find($x)['parent_id']);
    }

    public function testHiddenParentsAndEmptyHeadingsDisappearFromTheHeader(): void
    {
        $hidden = $this->addMenuItem(['label' => 'HiddenGroup', 'link_type' => 'group', 'is_visible' => '0']);
        $this->addMenuItem(['label' => 'InsideHidden', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $hidden]);
        $this->addMenuItem(['label' => 'EmptyGroup', 'link_type' => 'group']);

        $shown = $this->addMenuItem(['label' => 'ShownGroup', 'link_type' => 'group']);
        $this->addMenuItem(['label' => 'VisibleChild', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $shown]);
        $this->addMenuItem(['label' => 'HiddenChild', 'link_type' => 'route', 'route_target' => 'web.contact', 'parent_id' => (string) $shown, 'is_visible' => '0']);

        $this->withSession([]);
        $body = $this->get('/')->getBody();

        $this->assertStringNotContainsString('HiddenGroup', $body);
        $this->assertStringNotContainsString('InsideHidden', $body);
        $this->assertStringNotContainsString('EmptyGroup', $body);
        $this->assertStringContainsString('ShownGroup', $body);
        $this->assertStringContainsString('VisibleChild', $body);
        $this->assertStringNotContainsString('HiddenChild', $body);

        // The admin list still shows everything.
        $admin = $this->actingAs($this->admin)->get('/admin/navigation')->getBody();
        $this->assertStringContainsString('HiddenGroup', $admin);
        $this->assertStringContainsString('InsideHidden', $admin);
        $this->assertStringContainsString('EmptyGroup', $admin);
    }

    public function testDeletingAParentRemovesItsDropdownItems(): void
    {
        $menu = model(MenuItemModel::class);
        $a    = $this->addMenuItem(['label' => 'Group A', 'link_type' => 'group']);
        $this->addMenuItem(['label' => 'Kid one', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $a]);
        $this->addMenuItem(['label' => 'Kid two', 'link_type' => 'route', 'route_target' => 'web.contact', 'parent_id' => (string) $a]);
        $this->assertCount(7, $menu->ordered());

        $this->actingAs($this->admin)->post('/admin/navigation/' . $a . '/delete')->assertSessionHas('success');

        $this->assertCount(4, $menu->ordered());
        $this->assertNull($menu->where('label', 'Kid one')->first());
    }

    public function testDeletingAPageRemovesItsMenuItemAndThatItemsDropdown(): void
    {
        model(PageModel::class)->insert(['title' => 'Guides', 'slug' => 'guides', 'content' => 'x', 'status' => 'published', 'show_in_footer' => 0]);
        $pageId = (int) model(PageModel::class)->where('slug', 'guides')->first()['id'];

        $parent = $this->addMenuItem(['label' => 'Guides', 'link_type' => 'page', 'page_target' => 'guides']);
        $this->addMenuItem(['label' => 'Guide child', 'link_type' => 'route', 'route_target' => 'web.about', 'parent_id' => (string) $parent]);

        $this->actingAs($this->admin)->post('/admin/pages/' . $pageId . '/delete')->assertSessionHas('success');

        $this->assertNull(model(MenuItemModel::class)->where('label', 'Guide child')->first());
        $this->assertNull(model(MenuItemModel::class)->find($parent));
    }

    public function testAddSubItemLinkPreselectsTheParentAndTheLimitsApply(): void
    {
        $group = $this->addMenuItem(['label' => 'Limits', 'link_type' => 'group']);

        $page = $this->actingAs($this->admin)->get('/admin/navigation?parent=' . $group)->getBody();
        $this->assertMatchesRegularExpression('#<option value="' . $group . '" selected>#', $page);

        for ($i = 1; $i <= MenuItemModel::MAX_CHILDREN; $i++) {
            $this->addMenuItem(['label' => 'Child ' . $i, 'link_type' => 'custom', 'custom_target' => '/p/x' . $i, 'parent_id' => (string) $group]);
        }

        $this->assertSame(MenuItemModel::MAX_CHILDREN, model(MenuItemModel::class)->countChildren($group));

        $this->addMenuItem(['label' => 'One too many', 'link_type' => 'custom', 'custom_target' => '/p/many', 'parent_id' => (string) $group]);
        $this->assertNull(model(MenuItemModel::class)->where('label', 'One too many')->first());
    }

    /**
     * Posts the "add menu item" form as an admin and returns the new item's ID (0 when it was refused).
     *
     * @param array<string, string> $fields
     */
    private function addMenuItem(array $fields): int
    {
        $this->actingAs($this->admin)->post('/admin/navigation', $fields + ['is_visible' => '1']);

        $row = model(MenuItemModel::class)->where('label', $fields['label'])->orderBy('id', 'DESC')->first();

        return $row !== null ? (int) $row['id'] : 0;
    }

    public function testOnlyAdminsCanManagePagesAndNavigation(): void
    {
        $this->withSession([])->get('/admin/pages')->assertRedirect();
        $this->actingAs($this->student)->get('/admin/navigation')->assertRedirect();
        $this->actingAs($this->student)->post('/admin/pages', ['title' => 'Nope', 'status' => 'published'])->assertRedirect();
        $this->assertNull(model(PageModel::class)->where('title', 'Nope')->first());
    }

    public function testAdminScreensRender(): void
    {
        $pages = $this->actingAs($this->admin)->get('/admin/pages');
        $pages->assertOK();
        $this->assertStringContainsString('Built-in pages', $pages->getBody());

        $form = $this->actingAs($this->admin)->get('/admin/pages/new');
        $form->assertOK();
        $this->assertStringContainsString('Formatting help', $form->getBody());

        $nav = $this->actingAs($this->admin)->get('/admin/navigation');
        $nav->assertOK();
        $this->assertStringContainsString('Header menu', $nav->getBody());
    }
}
