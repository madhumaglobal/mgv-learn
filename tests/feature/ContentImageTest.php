<?php

use App\Libraries\UploadStorage;
use App\Models\BlogPostModel;
use App\Models\CourseModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class ContentImageTest extends FeatureTestCase
{
    use CourseFixtures;

    public function testCourseFormHasTheFormattingEditorWithImages(): void
    {
        $admin = $this->createAdmin();

        $page = $this->actingAs($admin)->get('/admin/courses/new');
        $page->assertOK();
        $html = (string) $page->getBody();

        $this->assertStringContainsString('data-mgv-editor', $html);
        $this->assertStringContainsString('data-upload-url="' . url_to('admin.content_images.create') . '"', $html);
        $this->assertStringContainsString('assets/js/mgv-editor.js', $html);
        $this->assertStringContainsString('name="description"', $html);
        $this->assertStringContainsString('aria-label="Image"', $html);
    }

    public function testUploadedImagesRenderAndFollowContentVisibility(): void
    {
        $admin = $this->createAdmin();
        $path  = $this->upload($admin);
        $file  = basename($path);

        $this->assertHidden($path);
        $this->actingAs($admin)->get($path)->assertHeader('Cache-Control', 'private, no-store');

        $url = (string) content_image_url($file);
        $this->assertStringEndsWith('/media/content/' . str_replace('.', '-', $file), $url);
        $this->actingAs($admin)->get((string) parse_url($url, PHP_URL_PATH))->assertHeader('Content-Type', 'image/png');

        $content = "Intro.\n\n![A \"quoted\" <chart>]({$path})\n\nOutro.";
        $this->actingAs($admin)->post('/admin/blog', [
            'title'   => 'With picture',
            'content' => $content,
            'status'  => BlogPostModel::STATUS_DRAFT,
        ])->assertRedirect();
        $post = model(BlogPostModel::class)->where('slug', 'with-picture')->first();
        $this->assertHidden($path);

        model(BlogPostModel::class)->update($post['id'], ['status' => BlogPostModel::STATUS_PUBLISHED]);

        $html = (string) $this->withSession([])->get('/blog/with-picture')->getBody();
        $this->assertStringContainsString(
            '<p><img src="' . content_image_url($file) . '" alt=\'A "quoted" &lt;chart&gt;\' loading="lazy"></p>',
            $html
        );
        $this->assertStringContainsString('name="description" content="Intro. Outro."', $html);
        $this->get($path)->assertHeader('Cache-Control', 'public, max-age=86400');

        $this->actingAs($admin)->post('/admin/blog/' . $post['id'], [
            'title'   => 'With picture',
            'content' => 'No picture now.',
            'status'  => BlogPostModel::STATUS_PUBLISHED,
        ])->assertRedirect();
        $this->assertNull(service('uploadStorage')->path(UploadStorage::CONTENT_IMAGES, $file));
    }

    public function testCourseDescriptionsRenderFormattingAndImages(): void
    {
        $admin  = $this->createAdmin();
        $path   = $this->upload($admin);
        $course = $this->createCourse($admin, [
            'status'       => CourseModel::STATUS_PUBLISHED,
            'published_at' => gmdate('Y-m-d H:i:s'),
            'description'  => "## Overview\n\n**Bold** text\n\n![]({$path})",
        ]);
        $this->createLesson($this->createSection($course));

        foreach (['/courses/' . $course['slug'], '/admin/courses/' . $course['id'] . '/preview'] as $uri) {
            $html = (string) $this->actingAs($admin)->get($uri)->getBody();
            $this->assertStringContainsString('<h2>Overview</h2>', $html);
            $this->assertStringContainsString('<strong>Bold</strong>', $html);
            $this->assertStringContainsString('<img src="' . content_image_url(basename($path)) . '" alt=""', $html);
        }

        $this->withSession([])->get($path)->assertHeader('Cache-Control', 'public, max-age=86400');

        service('courseManager')->delete($course);
        $this->assertNull(service('uploadStorage')->path(UploadStorage::CONTENT_IMAGES, basename($path)));
    }

    public function testOnlyUploadedContentImagesAreRendered(): void
    {
        helper('mgv');

        $html = format_page_content("![x](https://evil.example/a.png)\n\n![y](/media/content/../secret.png)");

        $this->assertStringNotContainsString('<img', $html);
    }

    public function testInvalidAndUnauthorizedUploadsAreRejected(): void
    {
        $admin = $this->createAdmin();

        $invalid = $this->actingAs($admin)->postWithFiles('/admin/content-images', [], [
            'image' => $this->fileEntry($this->makeFile('not an image', 'png'), 'fake.png', 'image/png'),
        ]);
        $invalid->assertStatus(422);
        $body = json_decode($invalid->getJSON(), true);
        $this->assertSame('The image is not a valid image.', $body['error']);
        $this->assertNotEmpty($body['csrf']);

        $student = $this->createUser();
        $denied  = $this->actingAs($student)->postWithFiles('/admin/content-images', [], [
            'image' => $this->fileEntry($this->makePng(), 'photo.png'),
        ]);
        $this->assertNotSame(201, $denied->response()->getStatusCode());
        $this->assertSame([], $this->storedFiles(UploadStorage::CONTENT_IMAGES));
    }

    /**
     * @param array<string, mixed> $admin
     */
    private function upload(array $admin): string
    {
        $result = $this->actingAs($admin)->postWithFiles('/admin/content-images', [], [
            'image' => $this->fileEntry($this->makePng(), 'photo.png'),
        ]);
        $result->assertStatus(201);

        $body = json_decode($result->getJSON(), true);
        $this->assertMatchesRegularExpression('#^/media/content/[a-f0-9]{32}\.png$#', $body['path']);
        $this->assertNotEmpty($body['csrf']);

        return $body['path'];
    }

    private function assertHidden(string $path): void
    {
        try {
            $this->withSession([])->get($path);
            $this->fail('Unpublished content images must not be public.');
        } catch (PageNotFoundException) {
        }
    }
}
