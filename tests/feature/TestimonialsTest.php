<?php

use App\Models\TestimonialModel;
use Config\Uploads;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;
use Tests\Support\UsesTemporaryUploads;

/**
 * Testimonials module: admin CRUD, video orientation selection
 * (horizontal 16:9 vs vertical 9:16), reordering, deletion, and display
 * before the footer across all public pages.
 *
 * @internal
 */
final class TestimonialsTest extends FeatureTestCase
{
    use CourseFixtures;
    use UsesTemporaryUploads;

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
        $this->withSession([]);
    }

    public function testAdminCanCreateImageAndVideoTestimonialsWithOrientations(): void
    {
        $previous = config(Uploads::class)->storagePath;
        $this->useTemporaryUploads();

        $index = $this->actingAs($this->admin)->get('/admin/testimonials');
        $index->assertOK();
        $index->assertSee('No testimonials yet');

        $newForm = $this->actingAs($this->admin)->get('/admin/testimonials/new');
        $newForm->assertOK();
        $newForm->assertSee('Horizontal (16:9)');
        $newForm->assertSee('Vertical (9:16)');
        $newForm->assertSee('No rating');

        try {
        // 1. Create an image/text testimonial
        $res1 = $this->actingAs($this->admin)->postWithFiles('/admin/testimonials', [
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'author_name'       => 'Priya Sharma',
            'author_role'       => 'Product Manager',
            'course_name'       => 'Product Strategy',
            'rating'            => '5',
            'quote'             => 'Clear lessons and practical templates I used immediately.',
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => TestimonialModel::STATUS_PUBLISHED,
        ], [
            'image' => $this->fileEntry($this->makePng(), 'priya.png', 'image/png'),
        ]);
        $res1->assertRedirect();

        // 2. Create a horizontal (16:9) video testimonial
        $res2 = $this->actingAs($this->admin)->post('/admin/testimonials', [
            'media_type'        => TestimonialModel::MEDIA_VIDEO,
            'video_url'         => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'author_name'       => 'Rohan Verma',
            'author_role'       => 'Senior Engineer',
            'course_name'       => 'System Design',
            'rating'            => '5',
            'quote'             => 'Best architecture walkthrough online.',
            'status'            => TestimonialModel::STATUS_PUBLISHED,
        ]);
        $res2->assertRedirect();

        // 3. Create a vertical (9:16) YouTube Shorts video testimonial
        $res3 = $this->actingAs($this->admin)->post('/admin/testimonials', [
            'media_type'        => TestimonialModel::MEDIA_VIDEO,
            'video_url'         => 'https://www.youtube.com/shorts/abcdefghijk',
            'video_orientation' => TestimonialModel::ORIENTATION_VERTICAL,
            'author_name'       => 'Ananya Patel',
            'author_role'       => 'UX Designer',
            'course_name'       => 'Design Systems',
            'rating'            => '4',
            'quote'             => 'Quick reel sharing how I landed my new role!',
            'status'            => TestimonialModel::STATUS_PUBLISHED,
        ]);
        $res3->assertRedirect();

        // 4. Create a draft testimonial (should not appear on public site)
        $res4 = $this->actingAs($this->admin)->postWithFiles('/admin/testimonials', [
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'author_name'       => 'Hidden Draft User',
            'rating'            => '5',
            'quote'             => 'This draft must stay hidden.',
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => TestimonialModel::STATUS_DRAFT,
        ], [
            'image' => $this->fileEntry($this->makePng(), 'draft.png', 'image/png'),
        ]);
        $res4->assertRedirect();

        $list = $this->actingAs($this->admin)->get('/admin/testimonials');
        $list->assertOK();
        $list->assertSee('New testimonial');
        $list->assertSee('Priya Sharma');
        $list->assertSee('Horizontal (16:9)');
        $list->assertSee('Vertical (9:16)');
        $list->assertSee('Hidden Draft User');

        // Verify public pages show published testimonials before <footer>
        foreach (['/', '/about', '/courses', '/contact'] as $path) {
            $page = $this->withSession([])->get($path);
            $page->assertOK();

            $html = (string) $page->response()->getBody();
            $this->assertStringContainsString('mgv-testimonials-section', $html, "Missing testimonials section on {$path}");
            $this->assertStringContainsString('Priya Sharma', $html);
            $this->assertStringContainsString('Rohan Verma', $html);
            $this->assertStringContainsString('Ananya Patel', $html);
            $this->assertStringContainsString('mgv-testimonial-card__media--horizontal', $html);
            $this->assertStringContainsString('mgv-testimonial-card__media--vertical', $html);
            $this->assertStringContainsString(esc('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0', 'attr'), $html);
            $this->assertStringContainsString(esc('https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0', 'attr'), $html);
            $this->assertStringContainsString('referrerpolicy="strict-origin-when-cross-origin"', $html);
            $this->assertStringNotContainsString('Hidden Draft User', $html);

            $sectionPos = strpos($html, 'mgv-testimonials-section');
            $footerPos  = strpos($html, '<footer');
            $this->assertIsInt($sectionPos);
            $this->assertIsInt($footerPos);
            $this->assertLessThan($footerPos, $sectionPos, "Testimonials section must render before footer on {$path}");
        }
        } finally {
            $this->removeTemporaryUploads();
            config(Uploads::class)->storagePath = $previous;
        }
    }

    public function testVideoTestimonialRequiresValidVideoUrl(): void
    {
        $res = $this->actingAs($this->admin)->post('/admin/testimonials', [
            'media_type'        => TestimonialModel::MEDIA_VIDEO,
            'video_url'         => 'https://example.com/not-a-video',
            'video_orientation' => TestimonialModel::ORIENTATION_VERTICAL,
            'author_name'       => 'Bad Video',
            'rating'            => '5',
            'status'            => TestimonialModel::STATUS_PUBLISHED,
        ]);

        $res->assertRedirect();
        $this->assertSame(0, model(TestimonialModel::class)->countAllResults());
    }

    public function testAdminCanEditReorderAndDeleteTestimonials(): void
    {
        $model = model(TestimonialModel::class);
        $firstId = (int) $model->insert([
            'author_name'       => 'First Learner',
            'rating'            => 5,
            'quote'             => 'First quote.',
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => TestimonialModel::STATUS_PUBLISHED,
            'sort_order'        => 1,
        ], true);

        $secondId = (int) $model->insert([
            'author_name'       => 'Second Learner',
            'rating'            => 5,
            'quote'             => 'Second quote.',
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => TestimonialModel::STATUS_PUBLISHED,
            'sort_order'        => 2,
        ], true);

        // Move second up
        $move = $this->actingAs($this->admin)->post("/admin/testimonials/{$secondId}/move", [
            'direction' => 'up',
        ]);
        $move->assertRedirect();

        $ordered = $model->published();
        $this->assertSame($secondId, (int) $ordered[0]['id']);
        $this->assertSame($firstId, (int) $ordered[1]['id']);

        // Update first to vertical video
        $update = $this->actingAs($this->admin)->post("/admin/testimonials/{$firstId}", [
            'media_type'        => TestimonialModel::MEDIA_VIDEO,
            'video_url'         => 'https://vimeo.com/123456789',
            'video_orientation' => TestimonialModel::ORIENTATION_VERTICAL,
            'author_name'       => 'First Learner Updated',
            'rating'            => '4',
            'quote'             => 'Updated vertical video quote.',
            'status'            => TestimonialModel::STATUS_PUBLISHED,
        ]);
        $update->assertRedirect();

        $updated = $model->find($firstId);
        $this->assertSame('First Learner Updated', $updated['author_name']);
        $this->assertSame(TestimonialModel::MEDIA_VIDEO, $updated['media_type']);
        $this->assertSame(TestimonialModel::ORIENTATION_VERTICAL, $updated['video_orientation']);
        $this->assertSame('https://vimeo.com/123456789', $updated['video_url']);

        // Delete second
        $delete = $this->actingAs($this->admin)->post("/admin/testimonials/{$secondId}/delete");
        $delete->assertRedirect();
        $this->assertNull($model->find($secondId));
    }

    public function testGuestsCannotAccessAdminTestimonials(): void
    {
        $res = $this->withSession([])->get('/admin/testimonials');
        $res->assertRedirect();
    }

    public function testTestimonialsCanBeHiddenPerPageAndPerCourse(): void
    {
        // Create one published testimonial so the section renders wherever enabled.
        model(TestimonialModel::class)->insert([
            'author_name'       => 'Meera Nair',
            'rating'            => 5,
            'quote'             => 'Visibility toggle verification quote.',
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => TestimonialModel::STATUS_PUBLISHED,
            'sort_order'        => 1,
        ]);

        // Create a published custom page with show_testimonials = 0
        $pageRes = $this->actingAs($this->admin)->post('/admin/pages', [
            'title'             => 'Privacy Policy',
            'slug'              => 'privacy-policy',
            'content'           => 'Our privacy terms.',
            'status'            => 'published',
            'show_in_footer'    => '1',
            'show_testimonials' => '0',
        ]);
        $pageRes->assertRedirect();

        // Create two published courses: one hiding testimonials, one showing them
        $courseHidden = $this->createCourse($this->admin, [
            'title'             => 'No Testimonials Course',
            'slug'              => 'no-testimonials-course',
            'status'            => \App\Models\CourseModel::STATUS_PUBLISHED,
            'show_testimonials' => 0,
        ]);
        $courseShown = $this->createCourse($this->admin, [
            'title'             => 'With Testimonials Course',
            'slug'              => 'with-testimonials-course',
            'status'            => \App\Models\CourseModel::STATUS_PUBLISHED,
            'show_testimonials' => 1,
        ]);

        // Hide testimonials on Home, About, Contact, and Courses catalog
        $this->actingAs($this->admin)->post('/admin/homepage', ['home_show_testimonials' => '0'])->assertRedirect();
        $this->actingAs($this->admin)->post('/admin/pages/about', ['about_show_testimonials' => '0'])->assertRedirect();
        $this->actingAs($this->admin)->post('/admin/pages/contact', ['contact_show_testimonials' => '0'])->assertRedirect();
        $this->actingAs($this->admin)->post('/admin/courses/catalog-testimonials', ['courses_show_testimonials' => '0'])->assertRedirect();

        // All toggled-off pages must omit the testimonials section
        foreach (['/', '/about', '/contact', '/courses', '/p/privacy-policy', '/courses/' . $courseHidden['slug']] as $hiddenPath) {
            $page = $this->withSession([])->get($hiddenPath);
            $page->assertOK();
            $this->assertStringNotContainsString(
                'mgv-testimonials-section',
                (string) $page->response()->getBody(),
                "Testimonials should be hidden on {$hiddenPath}"
            );
        }

        // The course with show_testimonials = 1 must still display testimonials
        $shownCoursePage = $this->withSession([])->get('/courses/' . $courseShown['slug']);
        $shownCoursePage->assertOK();
        $this->assertStringContainsString('mgv-testimonials-section', (string) $shownCoursePage->response()->getBody());
        $this->assertStringContainsString('Meera Nair', (string) $shownCoursePage->response()->getBody());

        // Toggle the hidden course back ON via the admin course update form
        $this->actingAs($this->admin)->post('/admin/courses/' . $courseHidden['id'], [
            'title'             => $courseHidden['title'],
            'slug'              => $courseHidden['slug'],
            'access_type'       => 'free',
            'is_featured'       => '0',
            'show_testimonials' => '1',
        ])->assertRedirect();

        $nowShown = $this->withSession([])->get('/courses/' . $courseHidden['slug']);
        $nowShown->assertOK();
        $this->assertStringContainsString('mgv-testimonials-section', (string) $nowShown->response()->getBody());
    }

    public function testAdminCanUpdateTestimonialsSectionHeadingAndText(): void
    {
        model(TestimonialModel::class)->insert([
            'author_name'       => 'Karan Mehta',
            'rating'            => 5,
            'quote'             => 'Great course experience.',
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => TestimonialModel::STATUS_PUBLISHED,
            'sort_order'        => 1,
        ]);

        $res = $this->actingAs($this->admin)->post('/admin/testimonials/section', [
            'testimonials_eyebrow'  => 'Student Reviews',
            'testimonials_heading'  => 'Loved by 10,000+ Graduates',
            'testimonials_subtitle' => 'Hear directly from alumni building real projects.',
        ]);
        $res->assertRedirect();

        $home = $this->withSession([])->get('/');
        $home->assertOK();
        $home->assertSee('Student Reviews');
        $home->assertSee('Loved by 10,000+ Graduates');
        $home->assertSee('Hear directly from alumni building real projects.');
    }

    public function testSiteMediaServesAboutStoryAndTestimonialImages(): void
    {
        $dir = rtrim(config(\Config\Uploads::class)->storagePath, '/\\') . '/site-branding/';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2ZkAAAAASUVORK5CYII='
        );

        $aboutFile     = bin2hex(random_bytes(16)) . '.png';
        $publishedFile = bin2hex(random_bytes(16)) . '.png';
        $draftFile     = bin2hex(random_bytes(16)) . '.png';

        file_put_contents($dir . $aboutFile, $pngBytes);
        file_put_contents($dir . $publishedFile, $pngBytes);
        file_put_contents($dir . $draftFile, $pngBytes);

        try {
            service('siteSettings')->save(['about_story_image' => $aboutFile]);

            model(TestimonialModel::class)->insert([
                'author_name'       => 'Public Photo Learner',
                'rating'            => 5,
                'quote'             => 'Loved it.',
                'media_type'        => TestimonialModel::MEDIA_IMAGE,
                'image'             => $publishedFile,
                'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
                'status'            => TestimonialModel::STATUS_PUBLISHED,
                'sort_order'        => 1,
            ]);

            model(TestimonialModel::class)->insert([
                'author_name'       => 'Draft Photo Learner',
                'rating'            => 5,
                'quote'             => 'Hidden.',
                'media_type'        => TestimonialModel::MEDIA_IMAGE,
                'image'             => $draftFile,
                'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
                'status'            => TestimonialModel::STATUS_DRAFT,
                'sort_order'        => 2,
            ]);

            // About story image is publicly served
            $aboutRes = $this->withSession([])->get('/media/site/' . $aboutFile);
            $aboutRes->assertStatus(200);
            $this->assertSame('image/png', $aboutRes->response()->getHeaderLine('Content-Type'));

            // Published testimonial image is publicly served
            $pubRes = $this->withSession([])->get('/media/site/' . $publishedFile);
            $pubRes->assertStatus(200);
            $this->assertSame('image/png', $pubRes->response()->getHeaderLine('Content-Type'));

            // Draft testimonial image is 200 for admins
            $draftAdmin = $this->actingAs($this->admin)->get('/media/site/' . $draftFile);
            $draftAdmin->assertStatus(200);

            // Draft testimonial image is 404 for guests
            $notFound = false;
            try {
                $draftGuest = $this->withSession([])->get('/media/site/' . $draftFile);
                $notFound   = $draftGuest->response()->getStatusCode() === 404;
            } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
                $notFound = true;
            }
            $this->assertTrue($notFound, 'Draft testimonial image must not be publicly accessible.');
        } finally {
            @unlink($dir . $aboutFile);
            @unlink($dir . $publishedFile);
            @unlink($dir . $draftFile);
        }
    }

    public function testPublicTestimonialsPageAndInfiniteScrollFeed(): void
    {
        $model = model(TestimonialModel::class);

        // Create 12 published testimonials (10 images + 2 videos) + 1 draft
        for ($i = 1; $i <= 12; $i++) {
            $isVideo = $i > 10;
            $model->insert([
                'author_name'       => 'Learner ' . $i,
                'rating'            => 5,
                'quote'             => 'Review number ' . $i,
                'media_type'        => $isVideo ? TestimonialModel::MEDIA_VIDEO : TestimonialModel::MEDIA_IMAGE,
                'video_url'         => $isVideo ? 'https://www.youtube.com/shorts/abcdefghijk' : null,
                'video_orientation' => $isVideo ? TestimonialModel::ORIENTATION_VERTICAL : TestimonialModel::ORIENTATION_HORIZONTAL,
                'status'            => TestimonialModel::STATUS_PUBLISHED,
                'sort_order'        => $i,
            ]);
        }

        $model->insert([
            'author_name'       => 'Draft Learner',
            'rating'            => 5,
            'quote'             => 'Should not appear.',
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => TestimonialModel::STATUS_DRAFT,
            'sort_order'        => 99,
        ]);

        // Page 1 renders first 10 items, sets hasMore=1, and omits duplicate before-footer section
        $page = $this->withSession([])->get('/testimonials');
        $page->assertOK();
        $html = (string) $page->response()->getBody();

        $this->assertStringContainsString('Learner 1', $html);
        $this->assertStringContainsString('Learner 10', $html);
        $this->assertStringNotContainsString('Learner 11', $html);
        $this->assertStringNotContainsString('Draft Learner', $html);
        $this->assertStringContainsString('data-has-more="1"', $html);
        $this->assertStringContainsString('data-next-page="2"', $html);
        $this->assertStringNotContainsString('mgv-testimonials-section', $html);

        // Infinite scroll feed page 2 returns items 11 & 12 and hasMore = false
        $feed = $this->withSession([])->get('/testimonials/feed?page=2');
        $feed->assertOK();
        $payload = json_decode((string) $feed->response()->getBody(), true);

        $this->assertIsArray($payload);
        $this->assertSame(2, $payload['count']);
        $this->assertFalse($payload['hasMore']);
        $this->assertSame(3, $payload['nextPage']);
        $this->assertStringContainsString('Learner 11', $payload['html']);
        $this->assertStringContainsString('Learner 12', $payload['html']);
        $this->assertStringContainsString('loading="lazy"', $payload['html']);

        // Video filter returns only the 2 video testimonials
        $videoFeed = $this->withSession([])->get('/testimonials/feed?page=1&type=video');
        $videoFeed->assertOK();
        $videoPayload = json_decode((string) $videoFeed->response()->getBody(), true);

        $this->assertSame(2, $videoPayload['count']);
        $this->assertFalse($videoPayload['hasMore']);
        $this->assertStringNotContainsString('Learner 1<', $videoPayload['html']);
        $this->assertStringContainsString('Learner 11', $videoPayload['html']);
    }

    public function testHomepageTestimonialsLoadMore(): void
    {
        $model = model(TestimonialModel::class);
        $pageSize = TestimonialModel::HOME_SECTION_PAGE;

        for ($i = 1; $i <= $pageSize + 2; $i++) {
            $isHorizontal = $i === $pageSize + 1;
            $model->insert([
                'author_name'       => 'Home Story ' . $i,
                'rating'            => 5,
                'quote'             => 'Homepage review ' . $i,
                'media_type'        => $isHorizontal ? TestimonialModel::MEDIA_VIDEO : TestimonialModel::MEDIA_IMAGE,
                'video_url'         => $isHorizontal ? 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' : null,
                'video_orientation' => $isHorizontal ? TestimonialModel::ORIENTATION_HORIZONTAL : TestimonialModel::ORIENTATION_VERTICAL,
                'status'            => TestimonialModel::STATUS_PUBLISHED,
                'sort_order'        => $i,
            ]);
        }

        $model->insert([
            'author_name'       => 'Hidden Home Draft',
            'rating'            => 5,
            'quote'             => 'Draft only.',
            'media_type'        => TestimonialModel::MEDIA_IMAGE,
            'video_orientation' => TestimonialModel::ORIENTATION_VERTICAL,
            'status'            => TestimonialModel::STATUS_DRAFT,
            'sort_order'        => 99,
        ]);

        foreach (['/', '/about', '/courses', '/contact'] as $path) {
            $page = $this->withSession([])->get($path);
            $page->assertOK();
            $html = (string) $page->response()->getBody();

            $this->assertStringContainsString('Home Story 1', $html, $path);
            $this->assertStringContainsString('Home Story ' . $pageSize, $html, $path);
            $this->assertStringNotContainsString('Home Story ' . ($pageSize + 1), $html, $path);
            $this->assertStringNotContainsString('Home Story ' . ($pageSize + 2), $html, $path);
            $this->assertStringNotContainsString('Hidden Home Draft', $html, $path);
            $this->assertStringContainsString('id="mgv-testimonials-load-more"', $html, $path);
            $this->assertStringContainsString('Load more', $html, $path);
            $this->assertStringContainsString('testimonials&#x2F;home-feed', $html, $path);
        }

        $feed = $this->withSession([])->get('/testimonials/home-feed?page=2');
        $feed->assertOK();
        $payload = json_decode((string) $feed->response()->getBody(), true);

        $this->assertIsArray($payload);
        $this->assertSame(2, $payload['count']);
        $this->assertFalse($payload['hasMore']);
        $this->assertSame(3, $payload['nextPage']);
        $this->assertStringContainsString('Home Story ' . ($pageSize + 1), $payload['horizontalHtml']);
        $this->assertStringContainsString('mgv-testimonial-card__media--horizontal', $payload['horizontalHtml']);
        $this->assertStringContainsString('loading="lazy"', $payload['horizontalHtml']);
        $this->assertStringContainsString('Home Story ' . ($pageSize + 2), $payload['verticalHtml']);
        $this->assertStringNotContainsString('Hidden Home Draft', $payload['verticalHtml'] . $payload['horizontalHtml']);
    }

    public function testTestimonialLoadModeAppliesOnEveryPublicPage(): void
    {
        $model = model(TestimonialModel::class);

        for ($i = 1; $i <= 12; $i++) {
            $model->insert([
                'author_name'       => 'Mode Story ' . $i,
                'rating'            => 5,
                'quote'             => 'Mode review ' . $i,
                'media_type'        => TestimonialModel::MEDIA_IMAGE,
                'video_orientation' => TestimonialModel::ORIENTATION_VERTICAL,
                'status'            => TestimonialModel::STATUS_PUBLISHED,
                'sort_order'        => $i,
            ]);
        }

        $form = $this->actingAs($this->admin)->get('/admin/testimonials');
        $form->assertOK();
        $form->assertSee('Load more button');
        $form->assertSee('Infinite scroll');

        $this->actingAs($this->admin)->post('/admin/testimonials/section', [
            'testimonials_heading'   => 'What our learners say',
            'testimonials_load_mode' => 'scroll',
        ])->assertSessionHas('success', 'Testimonials section saved.');

        foreach (['/', '/about', '/courses', '/contact', '/testimonials'] as $path) {
            $page = $this->withSession([])->get($path);
            $page->assertOK();
            $html = (string) $page->response()->getBody();
            $this->assertStringContainsString('data-load-mode="scroll"', $html, $path);
            $this->assertStringContainsString('testimonials-sentinel', $html, $path);
            $this->assertStringNotContainsString('id="mgv-testimonials-load-more"', $html, $path);
            $this->assertStringNotContainsString('id="testimonials-load-more"', $html, $path);
        }

        $this->actingAs($this->admin)->post('/admin/testimonials/section', [
            'testimonials_heading'   => 'What our learners say',
            'testimonials_load_mode' => 'button',
        ])->assertSessionHas('success', 'Testimonials section saved.');

        foreach (['/', '/about', '/testimonials'] as $path) {
            $page = $this->withSession([])->get($path);
            $page->assertOK();
            $html = (string) $page->response()->getBody();
            $this->assertStringContainsString('data-load-mode="button"', $html, $path);
            $this->assertStringContainsString('Load more', $html, $path);
            $this->assertStringNotContainsString('id="mgv-testimonials-sentinel"', $html, $path);
            $this->assertStringNotContainsString('id="testimonials-sentinel"', $html, $path);
        }
    }

    public function testAdminCanUploadATestimonialVideo(): void
    {
        $previous = config(Uploads::class)->storagePath;
        $this->useTemporaryUploads();

        try {
            $video = $this->makeFile("\x00\x00\x00\x18ftypisom\x00\x00\x00\x00isomiso2mp41", 'mp4');

            $created = $this->actingAs($this->admin)->postWithFiles('/admin/testimonials', [
                'media_type'        => TestimonialModel::MEDIA_VIDEO,
                'video_source'      => 'upload',
                'video_orientation' => TestimonialModel::ORIENTATION_VERTICAL,
                'author_name'       => 'Uploaded Learner',
                'rating'            => '5',
                'quote'             => 'Recorded on my phone.',
                'status'            => TestimonialModel::STATUS_PUBLISHED,
            ], [
                'video_file' => $this->fileEntry($video, 'story.mp4', 'video/mp4'),
            ]);
            $created->assertRedirect();

            $row = model(TestimonialModel::class)->where('author_name', 'Uploaded Learner')->first();
            $this->assertIsArray($row);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.mp4$/', (string) $row['video_file']);
            $this->assertNull($row['video_url']);

            $page = $this->withSession([])->get('/');
            $page->assertOK();
            $html = (string) $page->response()->getBody();
            $this->assertStringContainsString('<video', $html);
            $this->assertStringContainsString(str_replace('.', '-', $row['video_file']), $html);

            $media = $this->withSession([])->get('/media/testimonials/' . $row['video_file']);
            $media->assertStatus(200);
            $this->assertStringContainsString('video/mp4', $media->response()->getHeaderLine('Content-Type'));

            $invalid = $this->makeFile('this is not a video', 'mp4');
            $rejected = $this->actingAs($this->admin)->postWithFiles('/admin/testimonials', [
                'media_type'        => TestimonialModel::MEDIA_VIDEO,
                'video_source'      => 'upload',
                'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
                'author_name'       => 'Rejected Upload',
                'rating'            => '5',
                'status'            => TestimonialModel::STATUS_PUBLISHED,
            ], [
                'video_file' => $this->fileEntry($invalid, 'notes.mp4', 'video/mp4'),
            ]);
            $rejected->assertRedirect();
            $this->assertNull(model(TestimonialModel::class)->where('author_name', 'Rejected Upload')->first());
        } finally {
            $this->removeTemporaryUploads();
            config(Uploads::class)->storagePath = $previous;
        }
    }

    public function testTestimonialRequiresMediaAndAllowsBlankDetails(): void
    {
        $previous = config(Uploads::class)->storagePath;
        $this->useTemporaryUploads();

        try {
            $missingImage = $this->actingAs($this->admin)->post('/admin/testimonials', [
                'media_type' => TestimonialModel::MEDIA_IMAGE,
                'quote'      => 'Text alone is not enough.',
                'status'     => TestimonialModel::STATUS_PUBLISHED,
            ]);
            $missingImage->assertRedirect();
            $this->assertSame(0, model(TestimonialModel::class)->countAllResults());

            $image = $this->actingAs($this->admin)->postWithFiles('/admin/testimonials', [
                'media_type' => TestimonialModel::MEDIA_IMAGE,
                'status'     => TestimonialModel::STATUS_PUBLISHED,
            ], [
                'image' => $this->fileEntry($this->makePng(), 'only-image.png', 'image/png'),
            ]);
            $image->assertRedirect();

            $imageRow = model(TestimonialModel::class)->where('media_type', TestimonialModel::MEDIA_IMAGE)->first();
            $this->assertIsArray($imageRow);
            $this->assertNull($imageRow['author_name']);
            $this->assertNull($imageRow['rating']);
            $this->assertNull($imageRow['quote']);

            $home = $this->withSession([])->get('/');
            $home->assertOK();
            $homeHtml = (string) $home->response()->getBody();
            $this->assertStringContainsString(str_replace('.', '-', (string) $imageRow['image']), $homeHtml);
            $this->assertStringNotContainsString('mgv-testimonial-card__body', $homeHtml);

            $video = $this->actingAs($this->admin)->post('/admin/testimonials', [
                'media_type'        => TestimonialModel::MEDIA_VIDEO,
                'video_url'         => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'video_orientation' => TestimonialModel::ORIENTATION_HORIZONTAL,
                'status'            => TestimonialModel::STATUS_PUBLISHED,
            ]);
            $video->assertRedirect();

            $videoRow = model(TestimonialModel::class)->where('media_type', TestimonialModel::MEDIA_VIDEO)->first();
            $this->assertIsArray($videoRow);
            $this->assertNull($videoRow['author_name']);
            $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $videoRow['video_url']);

            $withVideo = $this->withSession([])->get('/');
            $withVideo->assertOK();
            $this->assertStringContainsString(
                'title="' . esc('Video testimonial', 'attr') . '"',
                (string) $withVideo->response()->getBody()
            );

            $shortName = $this->actingAs($this->admin)->postWithFiles('/admin/testimonials', [
                'media_type'  => TestimonialModel::MEDIA_IMAGE,
                'author_name' => 'A',
                'status'      => TestimonialModel::STATUS_PUBLISHED,
            ], [
                'image' => $this->fileEntry($this->makePng(), 'short.png', 'image/png'),
            ]);
            $shortName->assertRedirect();
            $this->assertSame(2, model(TestimonialModel::class)->countAllResults());
        } finally {
            $this->removeTemporaryUploads();
            config(Uploads::class)->storagePath = $previous;
        }
    }
}
