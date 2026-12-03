<?php

use App\Libraries\UploadStorage;
use App\Models\CourseModel;
use App\Models\CourseSectionModel;
use App\Models\LessonModel;
use App\Services\EnrollmentService;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class CourseManagementTest extends FeatureTestCase
{
    use CourseFixtures;

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
    }

    public function testCourseManagementIsAdminOnly(): void
    {
        $course  = $this->createCourse($this->admin);
        $section = $this->createSection($course);
        $lesson  = $this->createLesson($section);
        $student = $this->createUser();
        $id      = $course['id'];

        $gets = [
            '/admin/courses/new',
            "/admin/courses/{$id}/edit",
            "/admin/courses/{$id}/curriculum",
            "/admin/courses/{$id}/preview",
            "/admin/courses/{$id}/preview/lessons/{$lesson['id']}",
            "/admin/courses/{$id}/lessons/new",
            "/admin/courses/{$id}/lessons/{$lesson['id']}/edit",
            "/admin/courses/{$id}/lessons/{$lesson['id']}/file",
        ];
        $posts = [
            '/admin/courses',
            "/admin/courses/{$id}",
            "/admin/courses/{$id}/status",
            "/admin/courses/{$id}/delete",
            "/admin/courses/{$id}/sections",
            "/admin/courses/{$id}/sections/{$section['id']}",
            "/admin/courses/{$id}/sections/{$section['id']}/move",
            "/admin/courses/{$id}/sections/{$section['id']}/delete",
            "/admin/courses/{$id}/lessons",
            "/admin/courses/{$id}/lessons/{$lesson['id']}",
            "/admin/courses/{$id}/lessons/{$lesson['id']}/move",
            "/admin/courses/{$id}/lessons/{$lesson['id']}/delete",
        ];

        foreach ($gets as $path) {
            $this->withSession([])->get($path)->assertRedirectTo(url_to('admin.login'));
            $this->actingAs($student)->get($path)->assertRedirectTo(url_to('student.dashboard'));
        }

        foreach ($posts as $path) {
            $this->withSession([])->post($path, ['title' => 'Hijacked', 'status' => 'published', 'confirm_title' => $course['title']])
                ->assertRedirectTo(url_to('admin.login'));
            $this->actingAs($student)->post($path, ['title' => 'Hijacked', 'status' => 'published', 'confirm_title' => $course['title']])
                ->assertRedirectTo(url_to('student.dashboard'));
        }

        $this->seeInDatabase('courses', ['id' => $id, 'title' => $course['title'], 'status' => 'draft']);
        $this->seeInDatabase('lessons', ['id' => $lesson['id'], 'title' => $lesson['title']]);
    }

    public function testListingSearchesAndFiltersByStatus(): void
    {
        $this->createCourse($this->admin, ['title' => 'Advanced Photography', 'slug' => 'advanced-photography', 'status' => 'published']);
        $this->createCourse($this->admin, ['title' => 'Intro to Baking', 'slug' => 'intro-to-baking']);
        $this->createCourse($this->admin, ['title' => 'Old Photography Course', 'slug' => 'old-photo', 'status' => 'archived']);

        $result = $this->actingAs($this->admin)->get('/admin/courses');
        $result->assertOK();
        $result->assertSee('Advanced Photography');
        $result->assertSee('Intro to Baking');

        $search = $this->actingAs($this->admin)->get('/admin/courses?q=photo');
        $search->assertSee('Advanced Photography');
        $search->assertSee('Old Photography Course');
        $search->assertDontSee('Intro to Baking');

        $filtered = $this->actingAs($this->admin)->get('/admin/courses?q=photo&status=archived');
        $filtered->assertSee('Old Photography Course');
        $filtered->assertDontSee('Advanced Photography');

        $none = $this->actingAs($this->admin)->get('/admin/courses?q=zzz-no-match');
        $none->assertSee('No matching courses');

        $escaped = $this->actingAs($this->admin)->get('/admin/courses?q=' . rawurlencode('"><script>alert(1)</script>'));
        $escaped->assertDontSee('<script>alert(1)</script>');
    }

    public function testCreatingAFreeCourseStartsAsDraftWithGeneratedSlug(): void
    {
        $result = $this->actingAs($this->admin)->post('/admin/courses', [
            'title'             => 'Watercolor Basics',
            'slug'              => '',
            'short_description' => 'Learn to paint.',
            'description'       => "Paragraph one.\n\nParagraph two.",
            'access_type'       => 'free',
            'price'             => '99',
            'sale_price'        => '10',
        ]);

        $course = model(CourseModel::class)->findBySlug('watercolor-basics');
        $this->assertNotNull($course);
        $result->assertRedirectTo(url_to('admin.curriculum', $course['id']));

        $this->assertSame('draft', $course['status']);
        $this->assertSame((int) $this->admin['id'], (int) $course['created_by']);
        $this->assertEqualsWithDelta(0.0, (float) $course['price'], 0.001);
        $this->assertNull($course['sale_price']);

        $this->actingAs($this->admin)->post('/admin/courses', ['title' => 'Watercolor Basics', 'access_type' => 'free']);
        $this->assertNotNull(model(CourseModel::class)->findBySlug('watercolor-basics-2'));
    }

    public function testCustomSlugIsNormalizedAndMustBeUnique(): void
    {
        $this->actingAs($this->admin)->post('/admin/courses', [
            'title'       => 'Guitar',
            'slug'        => '  My Guitar Course!! ',
            'access_type' => 'free',
        ]);
        $this->assertNotNull(model(CourseModel::class)->findBySlug('my-guitar-course'));

        $result = $this->actingAs($this->admin)->post('/admin/courses', [
            'title'       => 'Another Guitar',
            'slug'        => 'my-guitar-course',
            'access_type' => 'free',
        ]);
        $result->assertRedirectTo(url_to('admin.courses.new'));
        $this->assertSame('Another course already uses this URL slug.', session('_ci_validation_errors')['slug'] ?? null);
    }

    public function testPaidCoursePricingIsValidated(): void
    {
        $missing = $this->actingAs($this->admin)->post('/admin/courses', ['title' => 'Paid Course', 'access_type' => 'paid', 'price' => '']);
        $missing->assertRedirectTo(url_to('admin.courses.new'));
        $this->assertArrayHasKey('price', session('_ci_validation_errors'));

        $this->actingAs($this->admin)->post('/admin/courses', ['title' => 'Paid Course', 'access_type' => 'paid', 'price' => '0']);
        $this->assertArrayHasKey('price', session('_ci_validation_errors'));

        $this->actingAs($this->admin)->post('/admin/courses', ['title' => 'Paid Course', 'access_type' => 'paid', 'price' => '50', 'sale_price' => '50']);
        $this->assertSame('The sale price must be lower than the regular price.', session('_ci_validation_errors')['sale_price'] ?? null);

        $this->actingAs($this->admin)->post('/admin/courses', ['title' => 'Paid Course', 'access_type' => 'paid', 'price' => '49.5', 'sale_price' => '19.99']);
        $course = model(CourseModel::class)->findBySlug('paid-course');
        $this->assertEqualsWithDelta(49.5, (float) $course['price'], 0.001);
        $this->assertEqualsWithDelta(19.99, (float) $course['sale_price'], 0.001);
        $this->assertSame('paid', $course['access_type']);

        $this->dontSeeInDatabase('courses', ['title' => 'Paid Course', 'price' => '0.00']);
    }

    public function testUpdatingACourseSavesDetailsAndSwitchingToFreeClearsPricing(): void
    {
        $course = $this->createCourse($this->admin, ['access_type' => 'paid', 'price' => '80.00', 'sale_price' => '40.00']);

        $result = $this->actingAs($this->admin)->post("/admin/courses/{$course['id']}", [
            'title'             => 'Renamed Course',
            'slug'              => $course['slug'],
            'short_description' => 'Updated summary',
            'description'       => '',
            'access_type'       => 'free',
            'price'             => '80',
            'sale_price'        => '40',
        ]);

        $result->assertRedirectTo(url_to('admin.courses.edit', $course['id']));
        $result->assertSessionHas('success', 'Course details saved.');

        $updated = model(CourseModel::class)->find($course['id']);
        $this->assertSame('Renamed Course', $updated['title']);
        $this->assertSame('free', $updated['access_type']);
        $this->assertEqualsWithDelta(0.0, (float) $updated['price'], 0.001);
        $this->assertNull($updated['sale_price']);
        $this->assertNull($updated['description']);

        $edit = $this->actingAs($this->admin)->get("/admin/courses/{$course['id']}/edit");
        $edit->assertOK();
        $edit->assertSee('Renamed Course');
    }

    public function testThumbnailUploadReplaceRemoveAndAccessControl(): void
    {
        $this->actingAs($this->admin);
        $this->postWithFiles('/admin/courses', ['title' => 'Visual Course', 'access_type' => 'free'], [
            'thumbnail' => $this->fileEntry($this->makePng(), 'cover.png'),
        ]);

        $course = model(CourseModel::class)->findBySlug('visual-course');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', (string) $course['thumbnail']);
        $this->assertSame([$course['thumbnail']], $this->storedFiles(UploadStorage::THUMBNAILS));

        $mediaUrl = '/media/course-thumbnails/' . $course['thumbnail'];

        $adminView = $this->actingAs($this->admin)->get($mediaUrl);
        $adminView->assertStatus(200);
        $adminView->assertHeader('Content-Type', 'image/png');
        $adminView->assertHeader('X-Content-Type-Options', 'nosniff');

        try {
            $this->withSession([])->get($mediaUrl);
            $this->fail('Draft course thumbnails must not be public.');
        } catch (PageNotFoundException) {
        }

        $old = $course['thumbnail'];
        $this->actingAs($this->admin);
        $this->postWithFiles("/admin/courses/{$course['id']}", ['title' => 'Visual Course', 'slug' => 'visual-course', 'access_type' => 'free'], [
            'thumbnail' => $this->fileEntry($this->makePng(32, 32), 'new.png'),
        ]);

        $replaced = model(CourseModel::class)->find($course['id']);
        $this->assertNotSame($old, $replaced['thumbnail']);
        $this->assertSame([$replaced['thumbnail']], $this->storedFiles(UploadStorage::THUMBNAILS), 'The old thumbnail must be deleted');

        model(CourseModel::class)->update($course['id'], ['status' => 'published']);
        $public = $this->withSession([])->get('/media/course-thumbnails/' . $replaced['thumbnail']);
        $public->assertStatus(200);
        $public->assertHeader('Cache-Control', 'public, max-age=86400');

        $this->actingAs($this->admin)->post("/admin/courses/{$course['id']}", [
            'title' => 'Visual Course', 'slug' => 'visual-course', 'access_type' => 'free', 'remove_thumbnail' => '1',
        ]);
        $this->assertNull(model(CourseModel::class)->find($course['id'])['thumbnail']);
        $this->assertSame([], $this->storedFiles(UploadStorage::THUMBNAILS));
    }

    public function testDisguisedOrInvalidThumbnailsAreRejected(): void
    {
        $cases = [
            'php renamed to png' => $this->fileEntry($this->makeFile('<?php system("id"); ?>', 'png'), 'shell.png', 'image/png'),
            'double extension'   => $this->fileEntry($this->makePng(), 'shell.php.png'),
            'svg'                => $this->fileEntry($this->makeFile('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'svg'), 'logo.svg'),
            'over the ini limit' => $this->fileEntry($this->makePng(), 'big.png', 'image/png', UPLOAD_ERR_INI_SIZE),
        ];

        foreach ($cases as $label => $entry) {
            $this->actingAs($this->admin);
            $result = $this->postWithFiles('/admin/courses', ['title' => 'Bad Thumb ' . $label, 'access_type' => 'free'], ['thumbnail' => $entry]);

            $result->assertRedirectTo(url_to('admin.courses.new'));
            $this->assertArrayHasKey('thumbnail', session('_ci_validation_errors') ?? [], $label);
        }

        $this->assertSame(0, model(CourseModel::class)->like('title', 'Bad Thumb')->countAllResults());
        $this->assertSame([], $this->storedFiles(UploadStorage::THUMBNAILS));
    }

    public function testPublishingRequiresAPublishedLessonAndStatusesCanChange(): void
    {
        $course = $this->createCourse($this->admin);
        $url    = "/admin/courses/{$course['id']}/status";

        $blocked = $this->actingAs($this->admin)->post($url, ['status' => 'published', 'return_to' => 'curriculum']);
        $blocked->assertRedirectTo(url_to('admin.curriculum', $course['id']));
        $blocked->assertSessionHas('error', 'Add at least one published lesson before publishing this course.');
        $this->seeInDatabase('courses', ['id' => $course['id'], 'status' => 'draft']);

        $section = $this->createSection($course);
        $this->createLesson($section, ['status' => 'draft']);
        $this->actingAs($this->admin)->post($url, ['status' => 'published']);
        $this->seeInDatabase('courses', ['id' => $course['id'], 'status' => 'draft']);

        $this->createLesson($section);
        $published = $this->actingAs($this->admin)->post($url, ['status' => 'published']);
        $published->assertRedirectTo(url_to('admin.courses.edit', $course['id']));
        $published->assertSessionHas('success', 'Course published.');
        $this->seeInDatabase('courses', ['id' => $course['id'], 'status' => 'published']);

        $this->actingAs($this->admin)->post($url, ['status' => 'draft']);
        $this->seeInDatabase('courses', ['id' => $course['id'], 'status' => 'draft']);

        $this->actingAs($this->admin)->post($url, ['status' => 'archived']);
        $this->seeInDatabase('courses', ['id' => $course['id'], 'status' => 'archived']);

        $this->actingAs($this->admin)->post($url, ['status' => 'deleted'])->assertSessionHas('error', 'Choose a valid course status.');
        $this->seeInDatabase('courses', ['id' => $course['id'], 'status' => 'archived']);
    }

    public function testCoursesWithEnrollmentsCannotBeDeletedButCanBeArchived(): void
    {
        $course  = $this->createCourse($this->admin, ['status' => 'published']);
        $student = $this->createUser();
        (new EnrollmentService())->enrollFree((int) $student['id'], (int) $course['id']);

        $result = $this->actingAs($this->admin)->post("/admin/courses/{$course['id']}/delete", ['confirm_title' => $course['title']]);

        $result->assertRedirectTo(url_to('admin.courses.edit', $course['id']));
        $this->assertStringContainsString('cannot be deleted', (string) session('error'));
        $this->seeInDatabase('courses', ['id' => $course['id']]);
        $this->seeInDatabase('enrollments', ['course_id' => $course['id'], 'user_id' => $student['id']]);

        $this->actingAs($this->admin)->get("/admin/courses/{$course['id']}/edit")->assertSee('Archive it instead');
    }

    public function testDeletingACourseRequiresConfirmationAndRemovesCurriculumAndFiles(): void
    {
        $this->actingAs($this->admin);
        $this->postWithFiles('/admin/courses', ['title' => 'Disposable', 'access_type' => 'free'], [
            'thumbnail' => $this->fileEntry($this->makePng(), 'cover.png'),
        ]);
        $course  = model(CourseModel::class)->findBySlug('disposable');
        $section = $this->createSection($course);

        $this->actingAs($this->admin);
        $this->postWithFiles("/admin/courses/{$course['id']}/lessons", [
            'title' => 'Handout', 'section_id' => $section['id'], 'lesson_type' => 'pdf', 'is_preview' => '0', 'status' => 'published',
        ], ['attachment' => $this->fileEntry($this->makePdf(), 'handout.pdf')]);
        $this->assertCount(1, $this->storedFiles(UploadStorage::LESSON_FILES));

        $wrong = $this->actingAs($this->admin)->post("/admin/courses/{$course['id']}/delete", ['confirm_title' => 'disposable']);
        $wrong->assertSessionHas('error', 'Type the exact course title to confirm deletion.');
        $this->seeInDatabase('courses', ['id' => $course['id']]);

        $deleted = $this->actingAs($this->admin)->post("/admin/courses/{$course['id']}/delete", ['confirm_title' => 'Disposable']);
        $deleted->assertRedirectTo(url_to('admin.courses'));

        $this->dontSeeInDatabase('courses', ['id' => $course['id']]);
        $this->assertSame(0, model(CourseSectionModel::class)->where('course_id', $course['id'])->countAllResults());
        $this->assertSame(0, model(LessonModel::class)->where('course_id', $course['id'])->countAllResults());
        $this->assertSame([], $this->storedFiles(UploadStorage::THUMBNAILS));
        $this->assertSame([], $this->storedFiles(UploadStorage::LESSON_FILES));
    }

    public function testUnknownCourseReturnsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->admin)->get('/admin/courses/999999/edit');
    }
}
