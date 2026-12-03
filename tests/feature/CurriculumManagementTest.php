<?php

use App\Libraries\UploadStorage;
use App\Models\CourseSectionModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class CurriculumManagementTest extends FeatureTestCase
{
    use CourseFixtures;

    private array $admin;

    private array $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin  = $this->createAdmin();
        $this->course = $this->createCourse($this->admin, ['title' => 'Curriculum Course', 'slug' => 'curriculum-course']);
        $this->actingAs($this->admin);
    }

    // ------------------------------------------------------------------
    // Sections
    // ------------------------------------------------------------------

    public function testSectionsCanBeAddedEditedAndValidated(): void
    {
        $base = "/admin/courses/{$this->course['id']}";

        $this->post("{$base}/sections", ['form_key' => 'section-new', 'title' => 'Getting Started', 'description' => 'Basics'])
            ->assertSessionHas('success', 'Section added.');
        $this->post("{$base}/sections", ['form_key' => 'section-new', 'title' => 'Going Further']);

        $sections = model(CourseSectionModel::class)->forCourse((int) $this->course['id']);
        $this->assertSame(['Getting Started', 'Going Further'], array_column($sections, 'title'));
        $this->assertSame([1, 2], array_map('intval', array_column($sections, 'sort_order')));

        $invalid = $this->post("{$base}/sections", ['form_key' => 'section-new', 'title' => '']);
        $invalid->assertRedirectTo(url_to('admin.curriculum', $this->course['id']) . '#add-section');
        $this->assertArrayHasKey('title', session('_ci_validation_errors'));
        $this->assertSame(2, model(CourseSectionModel::class)->where('course_id', $this->course['id'])->countAllResults());

        $this->post("{$base}/sections/{$sections[0]['id']}", ['form_key' => 'section-' . $sections[0]['id'], 'title' => 'Start Here', 'description' => '']);
        $updated = model(CourseSectionModel::class)->find($sections[0]['id']);
        $this->assertSame('Start Here', $updated['title']);
        $this->assertNull($updated['description']);

        $page = $this->get("{$base}/curriculum");
        $page->assertOK();
        $page->assertSee('Start Here');
        $page->assertSee('Going Further');
    }

    public function testSectionsCanBeReordered(): void
    {
        $first  = $this->createSection($this->course, 'First');
        $second = $this->createSection($this->course, 'Second');
        $third  = $this->createSection($this->course, 'Third');
        $base   = "/admin/courses/{$this->course['id']}/sections";

        $this->post("{$base}/{$third['id']}/move", ['direction' => 'up'])->assertSessionHas('success', 'Section order updated.');
        $this->assertSame([(int) $first['id'], (int) $third['id'], (int) $second['id']], $this->sectionOrder((int) $this->course['id']));

        $this->post("{$base}/{$first['id']}/move", ['direction' => 'down']);
        $this->assertSame([(int) $third['id'], (int) $first['id'], (int) $second['id']], $this->sectionOrder((int) $this->course['id']));

        $this->post("{$base}/{$third['id']}/move", ['direction' => 'up'])->assertSessionHas('info');
        $this->post("{$base}/{$third['id']}/move", ['direction' => 'sideways'])->assertSessionHas('info');

        $orders = array_map('intval', array_column(model(CourseSectionModel::class)->forCourse((int) $this->course['id']), 'sort_order'));
        $this->assertSame([1, 2, 3], $orders);
    }

    public function testDeletingASectionRemovesLessonsProgressAndFiles(): void
    {
        $keep    = $this->createSection($this->course, 'Keep');
        $doomed  = $this->createSection($this->course, 'Doomed');
        $after   = $this->createSection($this->course, 'After');
        $student = $this->createUser();

        $this->postWithFiles("/admin/courses/{$this->course['id']}/lessons", $this->lessonPost($doomed, ['lesson_type' => 'pdf', 'content' => '']), [
            'attachment' => $this->fileEntry($this->makePdf(), 'notes.pdf'),
        ]);
        $pdfLesson = model(LessonModel::class)->where('section_id', $doomed['id'])->first();
        model(LessonProgressModel::class)->markCompleted((int) $student['id'], (int) $this->course['id'], (int) $pdfLesson['id']);
        $keptLesson = $this->createLesson($keep);

        $result = $this->post("/admin/courses/{$this->course['id']}/sections/{$doomed['id']}/delete");
        $result->assertRedirectTo(url_to('admin.curriculum', $this->course['id']));

        $this->dontSeeInDatabase('course_sections', ['id' => $doomed['id']]);
        $this->dontSeeInDatabase('lessons', ['id' => $pdfLesson['id']]);
        $this->dontSeeInDatabase('lesson_progress', ['lesson_id' => $pdfLesson['id']]);
        $this->seeInDatabase('lessons', ['id' => $keptLesson['id']]);
        $this->assertSame([], $this->storedFiles(UploadStorage::LESSON_FILES));
        $this->assertSame([(int) $keep['id'], (int) $after['id']], $this->sectionOrder((int) $this->course['id']));
        $this->seeInDatabase('course_sections', ['id' => $after['id'], 'sort_order' => 2]);
    }

    // ------------------------------------------------------------------
    // Lessons
    // ------------------------------------------------------------------

    public function testTextLessonRequiresContentAndIsAppendedToItsSection(): void
    {
        $section = $this->createSection($this->course);
        $url     = "/admin/courses/{$this->course['id']}/lessons";

        $this->post($url, $this->lessonPost($section, ['content' => '']))->assertRedirect();
        $this->assertArrayHasKey('content', session('_ci_validation_errors'));

        $this->post($url, $this->lessonPost($section, ['title' => 'Welcome', 'duration_minutes' => '12', 'is_preview' => '1']))
            ->assertRedirectTo(url_to('admin.curriculum', $this->course['id']) . '#section-' . $section['id']);
        $this->post($url, $this->lessonPost($section, ['title' => 'Welcome']));

        $lessons = model(LessonModel::class)->forSection((int) $section['id']);
        $this->assertSame(['welcome', 'welcome-2'], array_column($lessons, 'slug'));
        $this->assertSame([1, 2], array_map('intval', array_column($lessons, 'sort_order')));
        $this->assertSame(720, (int) $lessons[0]['duration']);
        $this->assertSame(1, (int) $lessons[0]['is_preview']);
        $this->assertSame(0, (int) $lessons[1]['is_preview']);
        $this->assertNull($lessons[0]['video_url']);
        $this->assertNull($lessons[0]['attachment']);
    }

    public function testVideoLessonsAcceptOnlySupportedProviderLinks(): void
    {
        $section = $this->createSection($this->course);
        $url     = "/admin/courses/{$this->course['id']}/lessons";

        foreach ([
            '<iframe src="https://www.youtube.com/embed/M7lc1UVf-VE"></iframe>',
            'https://evil.example/watch?v=M7lc1UVf-VE',
            'javascript:alert(1)',
            '',
        ] as $bad) {
            $this->post($url, $this->lessonPost($section, ['lesson_type' => 'video', 'video_url' => $bad, 'content' => '']));
            $this->assertArrayHasKey('video_url', session('_ci_validation_errors') ?? [], $bad);
        }

        $this->assertSame(0, model(LessonModel::class)->where('course_id', $this->course['id'])->countAllResults());

        $this->post($url, $this->lessonPost($section, [
            'title' => 'Intro Video', 'lesson_type' => 'video', 'video_url' => 'https://youtu.be/M7lc1UVf-VE?t=10', 'content' => '',
        ]));

        $lesson = model(LessonModel::class)->where('course_id', $this->course['id'])->first();
        $this->assertSame('https://www.youtube.com/watch?v=M7lc1UVf-VE', $lesson['video_url']);
        $this->assertNull($lesson['content']);

        $preview = $this->get("/admin/courses/{$this->course['id']}/preview/lessons/{$lesson['id']}");
        $preview->assertOK();
        $preview->assertSee('src="https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0"');
        $preview->assertSee('referrerpolicy="strict-origin-when-cross-origin"');
    }

    public function testPdfLessonsValidateUploadsAndStreamToAdminsOnly(): void
    {
        $section = $this->createSection($this->course);
        $url     = "/admin/courses/{$this->course['id']}/lessons";

        $this->post($url, $this->lessonPost($section, ['lesson_type' => 'pdf', 'content' => '']));
        $this->assertSame('Upload a PDF file for this lesson.', session('_ci_validation_errors')['attachment'] ?? null);

        foreach ([
            'php disguised as pdf' => $this->fileEntry($this->makeFile('<?php phpinfo(); ?>', 'pdf'), 'notes.pdf', 'application/pdf'),
            'pdf renamed to php'   => $this->fileEntry($this->makePdf(), 'notes.php', 'application/pdf'),
            'double extension'     => $this->fileEntry($this->makePdf(), 'notes.php.pdf'),
            'too large for server' => $this->fileEntry($this->makePdf(), 'notes.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE),
        ] as $label => $entry) {
            $this->postWithFiles($url, $this->lessonPost($section, ['lesson_type' => 'pdf', 'content' => '']), ['attachment' => $entry]);
            $this->assertArrayHasKey('attachment', session('_ci_validation_errors') ?? [], $label);
        }

        $this->assertSame(0, model(LessonModel::class)->where('course_id', $this->course['id'])->countAllResults());
        $this->assertSame([], $this->storedFiles(UploadStorage::LESSON_FILES));

        $this->postWithFiles($url, $this->lessonPost($section, ['title' => 'Workbook', 'lesson_type' => 'pdf', 'content' => 'Print this.']), [
            'attachment' => $this->fileEntry($this->makePdf(), 'Workbook FINAL (2).pdf'),
        ]);

        $lesson = model(LessonModel::class)->where('course_id', $this->course['id'])->first();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.pdf$/', (string) $lesson['attachment']);
        $this->assertSame([$lesson['attachment']], $this->storedFiles(UploadStorage::LESSON_FILES));

        $fileUrl = "/admin/courses/{$this->course['id']}/lessons/{$lesson['id']}/file";
        $file    = $this->get($fileUrl);
        $file->assertStatus(200);
        $file->assertHeader('Content-Type', 'application/pdf');
        $file->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', $file->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('workbook.pdf', $file->response()->getHeaderLine('Content-Disposition'));

        $this->actingAs($this->createUser())->get($fileUrl)->assertRedirectTo(url_to('student.dashboard'));
    }

    public function testEditingALessonCanChangeTypeAndSectionAndCleansUpFiles(): void
    {
        $first  = $this->createSection($this->course, 'First');
        $second = $this->createSection($this->course, 'Second');
        $this->createLesson($second, ['title' => 'Existing']);

        $this->postWithFiles("/admin/courses/{$this->course['id']}/lessons", $this->lessonPost($first, ['title' => 'Handout', 'lesson_type' => 'pdf', 'content' => '']), [
            'attachment' => $this->fileEntry($this->makePdf(), 'handout.pdf'),
        ]);
        $lesson   = model(LessonModel::class)->where('title', 'Handout')->first();
        $sibling  = $this->createLesson($first, ['title' => 'Sibling']);
        $original = $lesson['attachment'];

        $this->post("/admin/courses/{$this->course['id']}/lessons/{$lesson['id']}", $this->lessonPost($first, [
            'title' => 'Handout', 'lesson_type' => 'pdf', 'content' => 'Kept without re-upload',
        ]))->assertSessionHas('success', 'Lesson saved.');
        $this->assertSame($original, model(LessonModel::class)->find($lesson['id'])['attachment']);

        $this->postWithFiles("/admin/courses/{$this->course['id']}/lessons/{$lesson['id']}", $this->lessonPost($first, [
            'title' => 'Handout', 'lesson_type' => 'pdf', 'content' => '',
        ]), ['attachment' => $this->fileEntry($this->makePdf(), 'v2.pdf')]);
        $replaced = model(LessonModel::class)->find($lesson['id'])['attachment'];
        $this->assertNotSame($original, $replaced);
        $this->assertSame([$replaced], $this->storedFiles(UploadStorage::LESSON_FILES));

        $this->post("/admin/courses/{$this->course['id']}/lessons/{$lesson['id']}", $this->lessonPost($second, [
            'title' => 'Reading Notes', 'lesson_type' => 'text', 'content' => 'Now a text lesson.',
        ]));

        $updated = model(LessonModel::class)->find($lesson['id']);
        $this->assertSame('text', $updated['lesson_type']);
        $this->assertSame('reading-notes', $updated['slug']);
        $this->assertNull($updated['attachment']);
        $this->assertSame((int) $second['id'], (int) $updated['section_id']);
        $this->assertSame(2, (int) $updated['sort_order'], 'Moved lessons go to the end of the target section');
        $this->assertSame([], $this->storedFiles(UploadStorage::LESSON_FILES));
        $this->seeInDatabase('lessons', ['id' => $sibling['id'], 'sort_order' => 1]);
    }

    public function testLessonsCanBeReorderedAndDeleted(): void
    {
        $section = $this->createSection($this->course);
        $a       = $this->createLesson($section, ['title' => 'Lesson A']);
        $b       = $this->createLesson($section, ['title' => 'Lesson B']);
        $c       = $this->createLesson($section, ['title' => 'Lesson C']);
        $base    = "/admin/courses/{$this->course['id']}/lessons";

        $this->post("{$base}/{$c['id']}/move", ['direction' => 'up'])->assertSessionHas('success', 'Lesson order updated.');
        $this->assertSame([(int) $a['id'], (int) $c['id'], (int) $b['id']], $this->lessonOrder((int) $section['id']));

        $this->post("{$base}/{$a['id']}/move", ['direction' => 'up'])->assertSessionHas('info');

        $student = $this->createUser();
        model(LessonProgressModel::class)->markCompleted((int) $student['id'], (int) $this->course['id'], (int) $c['id']);

        $this->post("{$base}/{$c['id']}/delete")->assertSessionHas('success');
        $this->dontSeeInDatabase('lessons', ['id' => $c['id']]);
        $this->dontSeeInDatabase('lesson_progress', ['lesson_id' => $c['id']]);
        $this->assertSame([(int) $a['id'], (int) $b['id']], $this->lessonOrder((int) $section['id']));
        $this->seeInDatabase('lessons', ['id' => $b['id'], 'sort_order' => 2]);
    }

    public function testDeletingTheLastPublishedLessonUnpublishesTheCourse(): void
    {
        $section = $this->createSection($this->course);
        $lesson  = $this->createLesson($section);
        model('CourseModel')->update($this->course['id'], ['status' => 'published']);

        $result = $this->post("/admin/courses/{$this->course['id']}/lessons/{$lesson['id']}/delete");

        $result->assertSessionHas('warning', 'The course was moved to draft because it no longer has any published lessons.');
        $this->seeInDatabase('courses', ['id' => $this->course['id'], 'status' => 'draft']);
    }

    public function testRecordsFromAnotherCourseCannotBeTouched(): void
    {
        $other        = $this->createCourse($this->admin);
        $otherSection = $this->createSection($other);
        $otherLesson  = $this->createLesson($otherSection);
        $ownSection   = $this->createSection($this->course);

        $this->post("/admin/courses/{$this->course['id']}/lessons", $this->lessonPost($otherSection));
        $this->assertSame('Choose a section of this course.', session('_ci_validation_errors')['section_id'] ?? null);
        $this->assertSame(0, model(LessonModel::class)->where('section_id', $otherSection['id'])->where('course_id', $this->course['id'])->countAllResults());

        $attempts = [
            fn () => $this->post("/admin/courses/{$this->course['id']}/lessons/{$otherLesson['id']}/delete"),
            fn () => $this->post("/admin/courses/{$this->course['id']}/lessons/{$otherLesson['id']}", $this->lessonPost($ownSection)),
            fn () => $this->get("/admin/courses/{$this->course['id']}/lessons/{$otherLesson['id']}/file"),
            fn () => $this->post("/admin/courses/{$this->course['id']}/sections/{$otherSection['id']}/delete"),
            fn () => $this->post("/admin/courses/{$this->course['id']}/sections/{$otherSection['id']}/move", ['direction' => 'up']),
        ];

        foreach ($attempts as $index => $attempt) {
            try {
                $attempt();
                $this->fail("Attempt {$index} should have been rejected.");
            } catch (PageNotFoundException) {
            }
        }

        $this->seeInDatabase('lessons', ['id' => $otherLesson['id'], 'section_id' => $otherSection['id'], 'title' => $otherLesson['title']]);
        $this->seeInDatabase('course_sections', ['id' => $otherSection['id']]);
    }

    public function testCoursePreviewShowsOnlyPublishedLessonsAndEscapesContent(): void
    {
        $section = $this->createSection($this->course, 'Module <b>One</b>');
        $this->createLesson($section, ['title' => 'Visible Lesson', 'is_preview' => 1, 'content' => "<script>alert('x')</script>\n\nSecond paragraph"]);
        $this->createLesson($section, ['title' => 'Hidden Draft', 'status' => 'draft']);

        $preview = $this->get("/admin/courses/{$this->course['id']}/preview");
        $preview->assertOK();
        $preview->assertSee('Visible Lesson');
        $preview->assertDontSee('Hidden Draft');
        $preview->assertSee('1 draft lesson is hidden');
        $preview->assertSee('Module &lt;b&gt;One&lt;/b&gt;');

        $visible = model(LessonModel::class)->where('title', 'Visible Lesson')->first();
        $lesson  = $this->get("/admin/courses/{$this->course['id']}/preview/lessons/{$visible['id']}");
        $lesson->assertOK();
        $lesson->assertDontSee("<script>alert('x')</script>");
        $lesson->assertSee('&lt;script&gt;');
        $lesson->assertSee('<p>Second paragraph</p>');
    }

    public function testNewLessonPageRequiresASection(): void
    {
        $this->get("/admin/courses/{$this->course['id']}/lessons/new")
            ->assertRedirectTo(url_to('admin.curriculum', $this->course['id']) . '#add-section');

        $section = $this->createSection($this->course, 'Only Section');
        $page    = $this->get("/admin/courses/{$this->course['id']}/lessons/new?section={$section['id']}");
        $page->assertOK();
        $page->assertSee('Only Section');
    }

    /**
     * @param array<string, mixed> $section
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function lessonPost(array $section, array $overrides = []): array
    {
        return array_merge([
            'title'            => 'Lesson Title',
            'section_id'       => (string) $section['id'],
            'lesson_type'      => 'text',
            'content'          => 'Lesson content.',
            'video_url'        => '',
            'duration_minutes' => '',
            'is_preview'       => '0',
            'status'           => 'published',
        ], $overrides);
    }
}
