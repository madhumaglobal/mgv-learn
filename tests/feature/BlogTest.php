<?php

use App\Libraries\UploadStorage;
use App\Models\BlogPostModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class BlogTest extends FeatureTestCase
{
    public function testPublishedPostsAppearWithImageAndSearchTags(): void
    {
        $admin = $this->createUser(['name' => 'Ada Admin', 'email' => 'ada@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $empty = $this->get('/blog');
        $empty->assertOK();
        $empty->assertSee('No articles yet');
        $emptyHtml = (string) $empty->getBody();
        $this->assertStringContainsString('<link rel="canonical" href="' . url_to('web.blog') . '">', $emptyHtml);
        $this->assertStringContainsString('property="og:type" content="website"', $emptyHtml);
        $this->assertStringNotContainsString('property="og:image"', $emptyHtml);

        $blocked = $this->actingAs($admin)->post('/admin/blog', [
            'title'  => 'Empty draft',
            'status' => BlogPostModel::STATUS_PUBLISHED,
        ]);
        $blocked->assertRedirect();
        $this->assertArrayHasKey('content', $_SESSION['_ci_validation_errors'] ?? []);
        $this->assertSame(0, model(BlogPostModel::class)->countAllResults());

        $created = $this->actingAs($admin)->postWithFiles('/admin/blog', [
            'title'            => 'How to teach online',
            'excerpt'          => 'A short guide for new instructors.',
            'content'          => "Start with a **clear promise**.\n\n<script>alert(1)</script>",
            'meta_title'       => 'Teach online',
            'meta_description' => 'A practical guide to teaching online.',
            'status'           => BlogPostModel::STATUS_PUBLISHED,
        ], [
            'featured_image' => $this->fileEntry($this->makePng(1600, 900), 'cover.png'),
        ]);
        $created->assertRedirect();
        $created->assertSessionHas('success', 'Post saved.');

        $post = model(BlogPostModel::class)->where('title', 'How to teach online')->first();
        $this->assertNotNull($post);
        $this->assertSame('how-to-teach-online', $post['slug']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', (string) $post['featured_image']);
        $this->assertNotEmpty($post['published_at']);

        $path = service('uploadStorage')->path(UploadStorage::BLOG_IMAGES, $post['featured_image']);
        $this->assertNotNull($path);
        $size = getimagesize($path) ?: [];
        $this->assertSame(1200, $size[0] ?? null);

        $draft = $this->actingAs($admin)->post('/admin/blog', [
            'title'   => 'Still writing',
            'slug'    => 'still-writing',
            'content' => 'Not ready.',
            'status'  => BlogPostModel::STATUS_DRAFT,
        ]);
        $draft->assertRedirect();

        $index = $this->withSession([])->get('/blog');
        $index->assertOK();
        $index->assertSee('How to teach online');
        $index->assertSee('A short guide for new instructors.');
        $index->assertDontSee('Still writing');

        $page = $this->get('/blog/how-to-teach-online');
        $page->assertOK();
        $html = (string) $page->getBody();
        $this->assertStringContainsString('<title>Teach online &mdash; ', $html);
        $this->assertStringContainsString('<h1 class="h2 fw-bold mb-2">How to teach online</h1>', $html);
        $this->assertStringContainsString('name="description" content="A practical guide to teaching online."', $html);
        $this->assertStringContainsString('<link rel="canonical" href="' . url_to('web.blog.show', 'how-to-teach-online') . '">', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:title" content="Teach online"', $html);
        $this->assertStringContainsString('property="og:image" content="' . blog_image_url($post['featured_image']) . '"', $html);
        $this->assertStringContainsString('name="twitter:card" content="summary_large_image"', $html);
        $this->assertStringContainsString('property="article:published_time"', $html);
        $this->assertStringContainsString('<strong>clear promise</strong>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('mgv-testimonials-section', $html);

        $image = $this->get('/media/blog/' . $post['featured_image']);
        $image->assertStatus(200);
        $image->assertHeader('Content-Type', 'image/png');
        $image->assertHeader('Cache-Control', 'public, max-age=86400');

        try {
            $this->get('/blog/still-writing');
            $this->fail('Draft posts must not be public.');
        } catch (PageNotFoundException) {
        }

        $this->actingAs($admin)->postWithFiles('/admin/blog', [
            'title'   => 'Hidden image',
            'slug'    => 'hidden-image',
            'content' => 'Draft with a picture.',
            'status'  => BlogPostModel::STATUS_DRAFT,
        ], [
            'featured_image' => $this->fileEntry($this->makePng(80, 40), 'draft.png'),
        ])->assertRedirect();

        $hiddenImage = model(BlogPostModel::class)->where('slug', 'hidden-image')->first();

        try {
            $this->withSession([])->get('/media/blog/' . $hiddenImage['featured_image']);
            $this->fail('Draft images must not be public.');
        } catch (PageNotFoundException) {
        }

        $preview = $this->actingAs($admin)->get('/media/blog/' . $hiddenImage['featured_image']);
        $preview->assertStatus(200);
        $preview->assertHeader('Cache-Control', 'private, no-store');

        $duplicate = $this->actingAs($admin)->post('/admin/blog', [
            'title'   => 'Another',
            'slug'    => 'how-to-teach-online',
            'content' => 'Taken.',
            'status'  => BlogPostModel::STATUS_DRAFT,
        ]);
        $duplicate->assertRedirect();
        $this->assertArrayHasKey('slug', $_SESSION['_ci_validation_errors'] ?? []);

        $removed = $this->actingAs($admin)->post('/admin/blog/' . $post['id'], [
            'title'                 => 'How to teach online',
            'excerpt'               => 'A short guide for new instructors.',
            'content'               => "Start with a **clear promise**.",
            'meta_title'            => 'Teach online',
            'meta_description'      => 'A practical guide to teaching online.',
            'status'                => BlogPostModel::STATUS_PUBLISHED,
            'remove_featured_image' => '1',
        ]);
        $removed->assertRedirectTo(url_to('admin.blog.edit', $post['id']));
        $this->assertNull(model(BlogPostModel::class)->find($post['id'])['featured_image']);

        $withoutImage = (string) $this->get('/blog/how-to-teach-online')->getBody();
        $this->assertStringNotContainsString('property="og:image"', $withoutImage);
        $this->assertStringContainsString('name="twitter:card" content="summary"', $withoutImage);

        $this->actingAs($admin)->post('/admin/blog/' . $post['id'] . '/delete')->assertRedirectTo(url_to('admin.blog'));
        $this->assertNull(model(BlogPostModel::class)->find($post['id']));
        $this->assertNull(service('uploadStorage')->path(UploadStorage::BLOG_IMAGES, $post['featured_image']));

        $menu = $this->actingAs($admin)->get('/admin/navigation');
        $menu->assertOK();
        $menu->assertSee('Blog');
        $menu->assertSee('web.blog');
    }

    public function testThePostFormHasAFormattingEditor(): void
    {
        $admin = $this->createUser(['role' => UserModel::ROLE_ADMIN]);

        $page = $this->actingAs($admin)->get('/admin/blog/new');
        $page->assertOK();
        $html = (string) $page->getBody();

        $this->assertStringContainsString('data-mgv-editor', $html);
        $this->assertStringContainsString('assets/js/mgv-editor.js', $html);
        $this->assertStringContainsString('name="content"', $html);

        foreach (['Bold', 'Italic', 'Heading', 'Subheading', 'Bulleted list', 'Numbered list', 'Link'] as $label) {
            $this->assertStringContainsString('aria-label="' . $label . '"', $html);
        }
    }
}
