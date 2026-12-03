<?php

use App\Filters\AuthFilter;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * Enrollment, the course player, progress, resume, and admin enrollment management.
 *
 * @internal
 */
final class LearningTest extends FeatureTestCase
{
    use CourseFixtures;

    private array $admin;

    private array $student;

    private array $course;

    /**
     * @var list<array<string, mixed>> Published lessons in curriculum order
     */
    private array $lessons = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->createAdmin();
        $this->student = $this->createUser(['name' => 'Priya Learner', 'email' => 'priya@example.com']);
        $this->course  = $this->publishedCourse(['title' => 'Flight Basics']);

        $first  = $this->createSection($this->course, 'Ground School');
        $second = $this->createSection($this->course, 'In the Air');

        $this->lessons[] = $this->createLesson($first, ['title' => 'Welcome Aboard', 'content' => 'Welcome text.', 'is_preview' => 1]);
        $this->lessons[] = $this->createLesson($first, ['title' => 'Instruments', 'content' => 'Instrument panel text.']);
        $this->createLesson($first, ['title' => 'Hidden Draft Lesson', 'status' => LessonModel::STATUS_DRAFT]);
        $this->lessons[] = $this->createLesson($second, ['title' => 'Takeoff', 'lesson_type' => LessonModel::TYPE_VIDEO, 'content' => '', 'video_url' => 'https://www.youtube.com/watch?v=M7lc1UVf-VE']);
    }

    // ------------------------------------------------------------------
    // Enrolling
    // ------------------------------------------------------------------

    public function testGuestIsSentToLoginAndBackToTheCourseAfterSigningIn(): void
    {
        $startUrl = "/student/courses/{$this->course['slug']}/enroll";

        $this->withSession([])->get($startUrl)->assertRedirectTo(url_to('web.login'));
        $this->assertStringEndsWith($startUrl, (string) $_SESSION[AuthFilter::INTENDED_URL_KEY]);

        $login = $this->withSession()->post('/login', ['email' => 'priya@example.com', 'password' => 'Password123']);
        $login->assertRedirectTo(site_url(ltrim($startUrl, '/')));

        $start = $this->actingAs($this->student)->get($startUrl);
        $start->assertRedirectTo(url_to('web.courses.show', $this->course['slug']) . '#enroll');
        $start->assertSessionHas('info');
        $this->assertNull($this->enrollment(), 'Opening the enroll link must not enroll by itself.');
    }

    public function testIntendedUrlOutsideTheStudentAreaIsIgnored(): void
    {
        $result = $this->withSession([AuthFilter::INTENDED_URL_KEY => 'https://evil.example/phish'])
            ->post('/login', ['email' => 'priya@example.com', 'password' => 'Password123']);

        $result->assertRedirectTo(url_to('student.dashboard'));
    }

    public function testStudentCanEnrollInAFreeCourseOnce(): void
    {
        $this->actingAs($this->student)->get("/courses/{$this->course['slug']}")->assertSee('Enroll for free');

        $result = $this->actingAs($this->student)->post("/student/courses/{$this->course['slug']}/enroll");

        $result->assertRedirectTo(url_to('student.learn', $this->course['slug']));
        $result->assertSessionHas('success');

        $enrollment = $this->enrollment();
        $this->assertSame(EnrollmentModel::TYPE_FREE, $enrollment['enrollment_type']);
        $this->assertSame(EnrollmentModel::STATUS_ACTIVE, $enrollment['status']);

        $this->actingAs($this->student)->post("/student/courses/{$this->course['slug']}/enroll")
            ->assertSessionHas('info', 'You are already enrolled in this course.');
        $this->assertSame(1, model(EnrollmentModel::class)->where('user_id', $this->student['id'])->countAllResults());
    }

    public function testPaidCourseCannotBeSelfEnrolled(): void
    {
        $paid = $this->publishedCourse(['access_type' => 'paid', 'price' => '49.00']);

        $result = $this->actingAs($this->student)->post("/student/courses/{$paid['slug']}/enroll");

        $result->assertRedirectTo(url_to('web.courses.show', $paid['slug']));
        $result->assertSessionHas('error', 'This course requires purchase before you can enroll.');
        $this->assertNull(model(EnrollmentModel::class)->findByUserAndCourse((int) $this->student['id'], (int) $paid['id']));
    }

    public function testDraftCourseCannotBeEnrolledOrStudied(): void
    {
        $draft = $this->createCourse($this->admin, ['status' => CourseModel::STATUS_DRAFT]);

        try {
            $this->actingAs($this->student)->post("/student/courses/{$draft['slug']}/enroll");
            $this->fail('Draft courses must not accept enrollments.');
        } catch (PageNotFoundException) {
        }

        $this->actingAs($this->student)->get("/student/learn/{$draft['slug']}")
            ->assertRedirectTo(url_to('student.courses'));
    }

    public function testAdminsCannotEnrollThemselves(): void
    {
        $this->actingAs($this->admin)->post("/student/courses/{$this->course['slug']}/enroll")
            ->assertRedirectTo(url_to('admin.dashboard'));

        $this->assertNull(model(EnrollmentModel::class)->findByUserAndCourse((int) $this->admin['id'], (int) $this->course['id']));
        $this->actingAs($this->admin)->get("/courses/{$this->course['slug']}")->assertSee('Manage course');
    }

    // ------------------------------------------------------------------
    // Course player
    // ------------------------------------------------------------------

    public function testOnlyEnrolledStudentsCanOpenProtectedLessons(): void
    {
        $protected = $this->lessons[1];
        $url       = "/student/learn/{$this->course['slug']}/lessons/{$protected['id']}";

        $this->actingAs($this->student)->get($url)
            ->assertRedirectTo(url_to('web.courses.show', $this->course['slug']) . '#enroll');

        $this->withSession([])->get("/courses/{$this->course['slug']}/lessons/{$protected['id']}")
            ->assertRedirectTo(url_to('web.courses.show', $this->course['slug']) . '#enroll');
        $this->actingAs($this->student)->get("/courses/{$this->course['slug']}/lessons/{$protected['id']}")
            ->assertRedirectTo(url_to('web.courses.show', $this->course['slug']) . '#enroll');

        $this->enroll();

        $page = $this->actingAs($this->student)->get($url);
        $page->assertOK();
        $page->assertSee('Instrument panel text.');
        $page->assertSee('Lesson 2 of 3');
        $page->assertSee('Mark as complete');
        $page->assertSee('Ground School');
        $page->assertSee('Takeoff');
        $page->assertDontSee('Hidden Draft Lesson');

        // Enrolled students opening a public preview URL go to the full player.
        $this->actingAs($this->student)->get("/courses/{$this->course['slug']}/lessons/{$this->lessons[0]['id']}")
            ->assertRedirectTo(url_to('student.learn.lesson', $this->course['slug'], $this->lessons[0]['id']));
    }

    public function testVideoLessonRendersOnlyTheSanitizedEmbed(): void
    {
        $this->enroll();

        $page = $this->actingAs($this->student)->get("/student/learn/{$this->course['slug']}/lessons/{$this->lessons[2]['id']}");

        $page->assertOK();
        $page->assertSee('https://www.youtube-nocookie.com/embed/M7lc1UVf-VE');
        $page->assertSee('Lesson 3 of 3');
    }

    public function testDraftOrForeignLessonsAreNotFoundInThePlayer(): void
    {
        $this->enroll();
        $draft   = model(LessonModel::class)->where('title', 'Hidden Draft Lesson')->first();
        $foreign = $this->createLesson($this->createSection($this->publishedCourse()));

        foreach ([$draft['id'], $foreign['id']] as $lessonId) {
            try {
                $this->actingAs($this->student)->get("/student/learn/{$this->course['slug']}/lessons/{$lessonId}");
                $this->fail("Lesson {$lessonId} must not open in this course.");
            } catch (PageNotFoundException) {
            }

            try {
                $this->actingAs($this->student)->post("/student/learn/{$this->course['slug']}/lessons/{$lessonId}/complete");
                $this->fail("Lesson {$lessonId} must not be completable in this course.");
            } catch (PageNotFoundException) {
            }
        }

        $this->assertSame(0, model(LessonProgressModel::class)->where('user_id', $this->student['id'])->countAllResults());
    }

    public function testCompletingLessonsTracksProgressAndCongratulatesAtTheEnd(): void
    {
        $this->enroll();
        $base = "/student/learn/{$this->course['slug']}/lessons";
        [$one, $two, $three] = $this->lessons;

        $this->actingAs($this->student)->post("{$base}/{$one['id']}/complete")
            ->assertSessionHas('success', 'Lesson completed.');

        $this->actingAs($this->student)->post("{$base}/{$two['id']}/complete", ['advance' => '1'])
            ->assertRedirectTo(url_to('student.learn.lesson', $this->course['slug'], $three['id']));

        $this->actingAs($this->student)->get("/courses/{$this->course['slug']}")->assertSee('2 of 3 lessons');

        $this->actingAs($this->student)->post("{$base}/{$one['id']}/incomplete")
            ->assertSessionHas('info', 'Lesson marked as not completed.');
        $this->assertSame([(int) $two['id']], $this->completedIds());

        $this->actingAs($this->student)->post("{$base}/{$one['id']}/complete");
        $this->actingAs($this->student)->post("{$base}/{$three['id']}/complete", ['advance' => '1'])
            ->assertSessionHas('success', 'Congratulations! You have completed “Flight Basics”.');

        // Completing twice does not create duplicate rows.
        $this->actingAs($this->student)->post("{$base}/{$three['id']}/complete");
        $this->assertSame(3, model(LessonProgressModel::class)->where('user_id', $this->student['id'])->countAllResults());

        $dashboard = $this->actingAs($this->student)->get('/student');
        $dashboard->assertOK();
        $dashboard->assertSee('Flight Basics');

        $completed = $this->actingAs($this->student)->get('/student/courses?filter=completed');
        $completed->assertSee('Flight Basics');
        $completed->assertSee('Review');
    }

    public function testProgressCannotBeChangedWithoutAnActiveEnrollment(): void
    {
        $this->actingAs($this->student)->post("/student/learn/{$this->course['slug']}/lessons/{$this->lessons[0]['id']}/complete")
            ->assertRedirectTo(url_to('web.courses.show', $this->course['slug']) . '#enroll');

        $this->assertSame([], $this->completedIds());
    }

    public function testContinueLearningResumesTheLastOpenedLesson(): void
    {
        $this->enroll();
        $resumeUrl = "/student/learn/{$this->course['slug']}";

        // Nothing opened yet: start at the first lesson.
        $this->actingAs($this->student)->get($resumeUrl)
            ->assertRedirectTo(url_to('student.learn.lesson', $this->course['slug'], $this->lessons[0]['id']));

        $this->actingAs($this->student)->get("{$resumeUrl}/lessons/{$this->lessons[2]['id']}")->assertOK();
        $this->assertSame((int) $this->lessons[2]['id'], (int) $this->enrollment()['last_lesson_id']);
        $this->assertNotNull($this->enrollment()['last_accessed_at']);

        $this->actingAs($this->student)->get($resumeUrl)
            ->assertRedirectTo(url_to('student.learn.lesson', $this->course['slug'], $this->lessons[2]['id']));

        $dashboard = $this->actingAs($this->student)->get('/student');
        $dashboard->assertSee('Continue learning');
        $dashboard->assertSee(url_to('student.learn.lesson', $this->course['slug'], $this->lessons[2]['id']));

        // If the last lesson is unpublished, resume from the first incomplete one.
        model(LessonModel::class)->update($this->lessons[2]['id'], ['status' => LessonModel::STATUS_DRAFT]);
        $this->actingAs($this->student)->post("/student/learn/{$this->course['slug']}/lessons/{$this->lessons[0]['id']}/complete");
        model(EnrollmentModel::class)->update($this->enrollment()['id'], ['last_lesson_id' => $this->lessons[2]['id']]);

        $this->actingAs($this->student)->get($resumeUrl)
            ->assertRedirectTo(url_to('student.learn.lesson', $this->course['slug'], $this->lessons[1]['id']));
    }

    public function testStudentsOnlySeeTheirOwnCoursesAndProgress(): void
    {
        $other = $this->createUser(['name' => 'Other Student', 'email' => 'other@example.com']);
        $private = $this->publishedCourse(['title' => 'Other Persons Course']);
        service('enrollments')->enrollFree((int) $other['id'], (int) $private['id']);
        service('enrollments')->enrollFree((int) $other['id'], (int) $this->course['id']);
        model(LessonProgressModel::class)->markCompleted((int) $other['id'], (int) $this->course['id'], (int) $this->lessons[0]['id']);

        $this->enroll();

        $myCourses = $this->actingAs($this->student)->get('/student/courses');
        $myCourses->assertSee('Flight Basics');
        $myCourses->assertDontSee('Other Persons Course');
        $myCourses->assertSee('0%');

        $this->actingAs($this->student)->get('/student')->assertDontSee('Other Persons Course');

        $this->actingAs($this->student)->get("/student/learn/{$private['slug']}")
            ->assertRedirectTo(url_to('web.courses.show', $private['slug']) . '#enroll');

        $this->assertSame([], $this->completedIds());
    }

    public function testSuspendedEnrollmentLosesAccessToProtectedLessons(): void
    {
        $enrollment = $this->enroll();
        model(EnrollmentModel::class)->update($enrollment['id'], ['status' => EnrollmentModel::STATUS_SUSPENDED]);

        $this->actingAs($this->student)->get("/student/learn/{$this->course['slug']}/lessons/{$this->lessons[1]['id']}")
            ->assertSessionHas('info', 'Your access to this course is suspended.');

        $page = $this->actingAs($this->student)->get("/courses/{$this->course['slug']}");
        $page->assertSee('Your access to this course is currently suspended.');
        $page->assertDontSee('Enroll for free');

        $this->actingAs($this->student)->post("/student/courses/{$this->course['slug']}/enroll")
            ->assertSessionHas('error');
        $this->assertSame(EnrollmentModel::STATUS_SUSPENDED, $this->enrollment()['status']);

        // Preview lessons stay public.
        $this->actingAs($this->student)->get("/courses/{$this->course['slug']}/lessons/{$this->lessons[0]['id']}")->assertOK();
    }

    public function testArchivingACourseClosesThePlayer(): void
    {
        $this->enroll();
        model(CourseModel::class)->update($this->course['id'], ['status' => CourseModel::STATUS_ARCHIVED]);

        $this->actingAs($this->student)->get("/student/learn/{$this->course['slug']}/lessons/{$this->lessons[1]['id']}")
            ->assertRedirectTo(url_to('student.courses'));

        $this->actingAs($this->student)->get('/student/courses')->assertSee('Flight Basics');
    }

    // ------------------------------------------------------------------
    // Admin enrollment management
    // ------------------------------------------------------------------

    public function testAdminCanManuallyEnrollAStudentInAPaidCourse(): void
    {
        $paid = $this->publishedCourse(['title' => 'Advanced Aerobatics', 'access_type' => 'paid', 'price' => '199.00']);
        $section = $this->createSection($paid);
        $lesson  = $this->createLesson($section, ['title' => 'Loops', 'content' => 'Loop technique.']);

        $result = $this->actingAs($this->admin)->post('/admin/enrollments', ['email' => ' PRIYA@example.com ', 'course_id' => $paid['id']]);

        $result->assertRedirectTo(url_to('admin.enrollments'));
        $result->assertSessionHas('success', 'Priya Learner is now enrolled in “Advanced Aerobatics”.');

        $enrollment = model(EnrollmentModel::class)->findByUserAndCourse((int) $this->student['id'], (int) $paid['id']);
        $this->assertSame(EnrollmentModel::TYPE_MANUAL, $enrollment['enrollment_type']);

        $this->actingAs($this->student)->get("/student/learn/{$paid['slug']}/lessons/{$lesson['id']}")
            ->assertSee('Loop technique.');

        $this->actingAs($this->admin)->post('/admin/enrollments', ['email' => 'priya@example.com', 'course_id' => $paid['id']])
            ->assertSessionHas('error', 'This student is already enrolled in this course.');

        $list = $this->actingAs($this->admin)->get('/admin/enrollments?q=aerobatics');
        $list->assertOK();
        $list->assertSee('Advanced Aerobatics');
        $list->assertSee('priya@example.com');
        $list->assertDontSee('Flight Basics</td>');
    }

    public function testManualEnrollmentValidatesStudentAndCourse(): void
    {
        $archived = $this->createCourse($this->admin, ['status' => CourseModel::STATUS_ARCHIVED]);

        $cases = [
            'unknown email'  => [['email' => 'nobody@example.com', 'course_id' => $this->course['id']], 'email'],
            'admin account'  => [['email' => $this->admin['email'], 'course_id' => $this->course['id']], 'email'],
            'invalid email'  => [['email' => 'not-an-email', 'course_id' => $this->course['id']], 'email'],
            'missing course' => [['email' => 'priya@example.com', 'course_id' => '999999'], 'course_id'],
            'archived'       => [['email' => 'priya@example.com', 'course_id' => $archived['id']], 'course_id'],
        ];

        foreach ($cases as $label => [$post, $field]) {
            $this->actingAs($this->admin)->post('/admin/enrollments', $post)->assertRedirectTo(url_to('admin.enrollments'));
            $this->assertArrayHasKey($field, session('_ci_validation_errors') ?? [], $label);
        }

        $this->assertSame(0, model(EnrollmentModel::class)->countAllResults());
    }

    public function testAdminCanSuspendAndRestoreAccess(): void
    {
        $enrollment = $this->enroll();
        $url        = "/admin/enrollments/{$enrollment['id']}/status";

        $this->actingAs($this->admin)->post($url, ['status' => 'suspended'])->assertSessionHas('success');
        $this->assertSame(EnrollmentModel::STATUS_SUSPENDED, $this->enrollment()['status']);
        $this->actingAs($this->admin)->get('/admin/enrollments')->assertSee('Restore access');

        $this->actingAs($this->student)->get("/student/learn/{$this->course['slug']}")
            ->assertRedirectTo(url_to('web.courses.show', $this->course['slug']) . '#enroll');

        $this->actingAs($this->admin)->post($url, ['status' => 'active'])->assertSessionHas('success', 'Access restored.');
        $this->assertSame(EnrollmentModel::STATUS_ACTIVE, $this->enrollment()['status']);

        $this->actingAs($this->admin)->post($url, ['status' => 'deleted'])->assertSessionHas('error', 'Choose a valid enrollment status.');
        $this->actingAs($this->admin)->post('/admin/enrollments/999999/status', ['status' => 'active'])->assertSessionHas('error', 'Enrollment not found.');
        $this->assertSame(EnrollmentModel::STATUS_ACTIVE, $this->enrollment()['status']);
    }

    public function testStudentsCannotManageEnrollments(): void
    {
        $enrollment = $this->enroll();

        $this->actingAs($this->student)->post('/admin/enrollments', ['email' => 'priya@example.com', 'course_id' => $this->course['id']])
            ->assertRedirectTo(url_to('student.dashboard'));
        $this->actingAs($this->student)->post("/admin/enrollments/{$enrollment['id']}/status", ['status' => 'suspended'])
            ->assertRedirectTo(url_to('student.dashboard'));

        $this->assertSame(EnrollmentModel::STATUS_ACTIVE, $this->enrollment()['status']);
    }

    public function testAdminCanFeatureACourseOnTheHomepage(): void
    {
        $this->actingAs($this->admin)->post("/admin/courses/{$this->course['id']}", [
            'title'       => 'Flight Basics',
            'slug'        => $this->course['slug'],
            'access_type' => 'free',
            'price'       => '',
            'is_featured' => '1',
        ])->assertSessionHas('success');

        $this->assertSame(1, (int) model(CourseModel::class)->find($this->course['id'])['is_featured']);
        $this->withSession([])->get('/')->assertSee('Featured courses');

        $this->actingAs($this->admin)->post("/admin/courses/{$this->course['id']}", [
            'title'       => 'Flight Basics',
            'slug'        => $this->course['slug'],
            'access_type' => 'free',
            'price'       => '',
            'is_featured' => '0',
        ]);
        $this->assertSame(0, (int) model(CourseModel::class)->find($this->course['id'])['is_featured']);
    }

    public function testPublishingSetsPublishedAt(): void
    {
        $draft = $this->createCourse($this->admin);
        $this->createLesson($this->createSection($draft));
        $this->assertNull($draft['published_at']);

        $this->actingAs($this->admin)->post("/admin/courses/{$draft['id']}/status", ['status' => 'published'])->assertSessionHas('success');

        $this->assertNotNull(model(CourseModel::class)->find($draft['id'])['published_at']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function publishedCourse(array $overrides = []): array
    {
        return $this->createCourse($this->admin, array_merge([
            'status'       => CourseModel::STATUS_PUBLISHED,
            'published_at' => gmdate('Y-m-d H:i:s'),
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    private function enroll(): array
    {
        return service('enrollments')->enrollFree((int) $this->student['id'], (int) $this->course['id']);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function enrollment(): ?array
    {
        return model(EnrollmentModel::class)->findByUserAndCourse((int) $this->student['id'], (int) $this->course['id']);
    }

    /**
     * @return list<int>
     */
    private function completedIds(): array
    {
        $ids = model(LessonProgressModel::class)->completedLessonIds((int) $this->student['id'], (int) $this->course['id']);
        sort($ids);

        return $ids;
    }
}
