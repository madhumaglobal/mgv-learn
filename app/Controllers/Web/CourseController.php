<?php

namespace App\Controllers\Web;

use App\Controllers\BaseController;
use App\Libraries\UploadStorage;
use App\Libraries\VideoEmbed;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\UserModel;
use App\Services\LearningService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Public course catalog, course pages, and free preview lessons.
 */
class CourseController extends BaseController
{
    private const PER_PAGE = 12;

    public function index(): string
    {
        $search = mb_substr(trim((string) $this->request->getGet('q')), 0, 100);
        $access = (string) $this->request->getGet('access');
        $access = in_array($access, [CourseModel::ACCESS_FREE, CourseModel::ACCESS_PAID], true) ? $access : '';
        $sort   = (string) $this->request->getGet('sort');
        $sort   = in_array($sort, CourseModel::CATALOG_SORTS, true) ? $sort : 'order';

        $courses = model(CourseModel::class);
        $rows    = $courses->catalog($search, $access, $sort)->paginate(self::PER_PAGE);

        return $this->render('web/courses/index', [
            'pageTitle'       => 'Courses',
            'metaDescription' => 'Browse all courses available on ' . $this->settings->get('site_name') . '.',
            'activeNav'       => 'courses',
            'courses'         => $rows,
            'pager'           => $courses->pager,
            'search'           => $search,
            'access'           => $access,
            'sort'             => $sort,
            'showTestimonials' => $this->settings->get('courses_show_testimonials', '1') === '1',
        ]);
    }

    public function show(string $slug): string
    {
        $course   = $this->findCourse($slug);
        $learning = $this->learning();
        $outline  = $learning->outline((int) $course['id']);
        $lessons  = LearningService::lessonSequence($outline);
        $user     = $this->auth->user();
        $isStudent = $user !== null && $user['role'] === UserModel::ROLE_STUDENT;

        $enrollment = $isStudent ? $learning->enrollment((int) $user['id'], (int) $course['id']) : null;
        $hasAccess  = EnrollmentModel::grantsAccess($enrollment);
        $progress   = $hasAccess ? $learning->progress((int) $user['id'], (int) $course['id'], $lessons) : null;

        $cta = match (true) {
            $user !== null && $user['role'] === UserModel::ROLE_ADMIN => 'admin',
            CourseModel::isExternal($course)                          => CourseModel::ACCESS_EXTERNAL,
            $hasAccess                                                => 'enrolled',
            $enrollment !== null                                      => 'suspended',
            default                                                   => $course['access_type'],
        };

        $externalUrl = CourseModel::isExternal($course)
            ? \App\Services\SiteNavigation::safeUrl($course['external_url'] ?? null)
            : null;

        return $this->render('web/courses/show', [
            'pageTitle'       => $course['title'],
            'metaDescription' => (string) ($course['short_description'] ?? ''),
            'activeNav'       => 'courses',
            'course'          => $course,
            'outline'         => $outline,
            'lessonCount'     => count($lessons),
            'previewCount'    => count(array_filter($lessons, static fn (array $l): bool => (int) $l['is_preview'] === 1)),
            'totalDuration'   => (int) array_sum(array_column($lessons, 'duration')),
            'cta'             => $cta,
            'externalUrl'     => $externalUrl,
            'hasAccess'       => $hasAccess,
            'progress'        => $progress,
            'resumeLesson'    => $hasAccess ? $learning->resumeLesson($enrollment, $lessons, $progress['completedIds']) : null,
            'contactUrl'      => url_to('web.contact') . '?' . http_build_query(['course' => $course['slug']]),
            'contactOpen'     => true, // The contact form always works: enquiries are saved even without email.
            'checkoutOpen'     => $cta === CourseModel::ACCESS_PAID && service('payments')->checkoutAvailable(),
            'gatewayLabel'     => service('payments')->default()->label(),
            'showTestimonials' => (int) ($course['show_testimonials'] ?? 1) === 1,
        ]);
    }

    /**
     * Free preview lesson, open to everyone. Enrolled students are sent to the
     * full learning view; locked lessons send visitors back to the course page.
     */
    public function lesson(string $slug, int $lessonId): string|RedirectResponse
    {
        $course   = $this->findCourse($slug);
        $learning = $this->learning();
        $lesson   = $learning->publishedLesson($course, $lessonId) ?? throw PageNotFoundException::forPageNotFound();
        $user     = $this->auth->user();

        if ($learning->isEnrolledStudent($user, $course)) {
            return redirect()->to(url_to('student.learn.lesson', $course['slug'], $lessonId));
        }

        if (! $learning->canAccessLesson($user, $course, $lesson)) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'Enroll in this course to unlock “' . $lesson['title'] . '”.');
        }

        $outline = $learning->outline((int) $course['id']);
        $lessons = LearningService::lessonSequence($outline);
        $previews = array_values(array_filter($lessons, static fn (array $l): bool => (int) $l['is_preview'] === 1));

        return $this->render('web/courses/lesson', [
            'pageTitle'   => $lesson['title'] . ' · ' . $course['title'],
            'activeNav'   => 'courses',
            'course'      => $course,
            'lesson'      => $lesson,
            'outline'     => $outline,
            'lessonCount' => count($lessons),
            'previews'    => $previews,
            'video'            => $lesson['lesson_type'] === LessonModel::TYPE_VIDEO ? VideoEmbed::parse($lesson['video_url']) : null,
            'fileUrl'          => $this->lessonFileUrl($course, $lesson),
            'showTestimonials' => (int) ($course['show_testimonials'] ?? 1) === 1,
        ]);
    }

    /**
     * Streams a lesson PDF to anyone allowed to open the lesson.
     * Add ?download=1 to download instead of viewing inline.
     */
    public function file(string $slug, int $lessonId): DownloadResponse
    {
        $course = $this->findCourse($slug);
        $lesson = $this->learning()->publishedLesson($course, $lessonId);

        if ($lesson === null || $lesson['lesson_type'] !== LessonModel::TYPE_PDF
            || ! $this->learning()->canAccessLesson($this->auth->user(), $course, $lesson)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $path = service('uploadStorage')->path(UploadStorage::LESSON_FILES, $lesson['attachment']);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->inlineFile(
            $path,
            $lesson['slug'] . '.pdf',
            'application/pdf',
            'private, no-store',
            $this->request->getGet('download') === '1'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function findCourse(string $slug): array
    {
        return model(CourseModel::class)->findPublishedBySlug($slug) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function learning(): LearningService
    {
        return service('learning');
    }

    /**
     * @param array<string, mixed> $course
     * @param array<string, mixed> $lesson
     */
    private function lessonFileUrl(array $course, array $lesson): ?string
    {
        if ($lesson['lesson_type'] !== LessonModel::TYPE_PDF
            || service('uploadStorage')->path(UploadStorage::LESSON_FILES, $lesson['attachment']) === null) {
            return null;
        }

        return url_to('web.lessons.file', $course['slug'], (int) $lesson['id']);
    }
}
