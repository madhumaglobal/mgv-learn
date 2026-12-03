<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Libraries\UploadStorage;
use App\Libraries\VideoEmbed;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Services\LearningService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * The course player for enrolled students.
 *
 * Every action re-checks that the course is published and that the signed-in
 * student has an active enrollment; lessons are always looked up through the course.
 */
class LearnController extends BaseController
{
    /**
     * Opens the lesson the student should continue with.
     */
    public function course(string $slug): RedirectResponse
    {
        $context = $this->context($slug);

        if ($context instanceof RedirectResponse) {
            return $context;
        }

        [$course, $enrollment] = $context;

        $learning = $this->learning();
        $lessons  = LearningService::lessonSequence($learning->outline((int) $course['id']));

        if ($lessons === []) {
            return redirect()->to(url_to('student.courses'))->with('info', 'This course has no lessons yet.');
        }

        $progress = $learning->progress((int) $this->auth->id(), (int) $course['id'], $lessons);
        $lesson   = $learning->resumeLesson($enrollment, $lessons, $progress['completedIds']);

        return redirect()->to(url_to('student.learn.lesson', $course['slug'], (int) $lesson['id']));
    }

    public function lesson(string $slug, int $lessonId): string|RedirectResponse
    {
        $context = $this->context($slug);

        if ($context instanceof RedirectResponse) {
            return $context;
        }

        [$course, $enrollment] = $context;

        $learning = $this->learning();
        $lesson   = $learning->publishedLesson($course, $lessonId) ?? throw PageNotFoundException::forPageNotFound();
        $outline  = $learning->outline((int) $course['id']);
        $lessons  = LearningService::lessonSequence($outline);
        $progress = $learning->progress((int) $this->auth->id(), (int) $course['id'], $lessons);
        $position = array_search($lessonId, array_map('intval', array_column($lessons, 'id')), true);

        $learning->recordVisit($enrollment, $lessonId);

        $section = null;

        foreach ($outline as $item) {
            if ((int) $item['id'] === (int) $lesson['section_id']) {
                $section = $item;
                break;
            }
        }

        $hasFile = $lesson['lesson_type'] === LessonModel::TYPE_PDF
            && service('uploadStorage')->path(UploadStorage::LESSON_FILES, $lesson['attachment']) !== null;

        return $this->render('student/learn/lesson', [
            'pageTitle'   => $lesson['title'] . ' · ' . $course['title'],
            'course'      => $course,
            'lesson'      => $lesson,
            'section'     => $section,
            'outline'     => $outline,
            'progress'    => $progress,
            'isCompleted' => in_array($lessonId, $progress['completedIds'], true),
            'position'    => $position === false ? 0 : $position + 1,
            'lessonTotal' => count($lessons),
            'previous'    => $position !== false && $position > 0 ? $lessons[$position - 1] : null,
            'next'        => $position !== false && isset($lessons[$position + 1]) ? $lessons[$position + 1] : null,
            'video'       => $lesson['lesson_type'] === LessonModel::TYPE_VIDEO ? VideoEmbed::parse($lesson['video_url']) : null,
            'fileUrl'     => $hasFile ? url_to('web.lessons.file', $course['slug'], $lessonId) : null,
        ]);
    }

    public function complete(string $slug, int $lessonId): RedirectResponse
    {
        return $this->setCompleted($slug, $lessonId, true);
    }

    public function incomplete(string $slug, int $lessonId): RedirectResponse
    {
        return $this->setCompleted($slug, $lessonId, false);
    }

    private function setCompleted(string $slug, int $lessonId, bool $completed): RedirectResponse
    {
        $context = $this->context($slug);

        if ($context instanceof RedirectResponse) {
            return $context;
        }

        [$course] = $context;

        $learning = $this->learning();
        $lesson   = $learning->publishedLesson($course, $lessonId) ?? throw PageNotFoundException::forPageNotFound();
        $userId   = (int) $this->auth->id();
        $lessonUrl = url_to('student.learn.lesson', $course['slug'], $lessonId);

        try {
            $learning->setCompleted($userId, $lesson, $completed);
        } catch (\Throwable $e) {
            log_message('error', 'Saving progress for user {user} lesson {lesson} failed: {message}', [
                'user' => $userId, 'lesson' => $lessonId, 'message' => $e->getMessage(),
            ]);

            return redirect()->to($lessonUrl)->with('error', 'Your progress could not be saved. Please try again.');
        }

        if (! $completed) {
            return redirect()->to($lessonUrl)->with('info', 'Lesson marked as not completed.');
        }

        $lessons  = LearningService::lessonSequence($learning->outline((int) $course['id']));
        $progress = $learning->progress($userId, (int) $course['id'], $lessons);

        if ($progress['total'] > 0 && $progress['completed'] === $progress['total']) {
            return redirect()->to($lessonUrl)->with('success', 'Congratulations! You have completed “' . $course['title'] . '”.');
        }

        if ($this->request->getPost('advance') === '1') {
            $ids      = array_map('intval', array_column($lessons, 'id'));
            $position = array_search($lessonId, $ids, true);

            if ($position !== false && isset($ids[$position + 1])) {
                return redirect()->to(url_to('student.learn.lesson', $course['slug'], $ids[$position + 1]));
            }
        }

        return redirect()->to($lessonUrl)->with('success', 'Lesson completed.');
    }

    /**
     * The published course and the student's enrollment, or a redirect when
     * the student may not study it.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}|RedirectResponse
     */
    private function context(string $slug): array|RedirectResponse
    {
        $course = model(CourseModel::class)->findPublishedBySlug($slug);

        if ($course === null) {
            return redirect()->to(url_to('student.courses'))->with('error', 'That course is not available.');
        }

        $enrollment = $this->learning()->enrollment((int) $this->auth->id(), (int) $course['id']);

        if (! EnrollmentModel::grantsAccess($enrollment)) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')->with(
                'info',
                $enrollment === null ? 'Enroll in this course to start learning.' : 'Your access to this course is suspended.'
            );
        }

        return [$course, $enrollment];
    }

    private function learning(): LearningService
    {
        return service('learning');
    }
}
