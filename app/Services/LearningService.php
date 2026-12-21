<?php

namespace App\Services;

use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\UserModel;
use CodeIgniter\Events\Events;
use RuntimeException;

/**
 * Lesson access rules, course progress, and "continue learning" state.
 *
 * Access rules:
 * - Only published lessons of published courses are ever shown.
 * - Free preview lessons are open to everyone, including guests.
 * - Every other lesson requires a student account with an active (or completed) enrollment.
 */
class LearningService
{
    private readonly EnrollmentModel $enrollments;

    private readonly LessonProgressModel $progress;

    private readonly LessonModel $lessons;

    public function __construct(private readonly CurriculumService $curriculum)
    {
        $this->enrollments = model(EnrollmentModel::class);
        $this->progress    = model(LessonProgressModel::class);
        $this->lessons     = model(LessonModel::class);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function enrollment(?int $userId, int $courseId): ?array
    {
        return $userId === null ? null : $this->enrollments->findByUserAndCourse($userId, $courseId);
    }

    /**
     * A published lesson that belongs to the given course, or null.
     *
     * @param array<string, mixed> $course
     *
     * @return array<string, mixed>|null
     */
    public function publishedLesson(array $course, int $lessonId): ?array
    {
        return $this->lessons->where('id', $lessonId)
            ->where('course_id', (int) $course['id'])
            ->where('status', LessonModel::STATUS_PUBLISHED)
            ->first();
    }

    /**
     * @param array<string, mixed>|null $user   Signed-in user, or null for guests
     * @param array<string, mixed>      $course
     * @param array<string, mixed>      $lesson
     */
    public function canAccessLesson(?array $user, array $course, array $lesson): bool
    {
        if ($course['status'] !== CourseModel::STATUS_PUBLISHED
            || $lesson['status'] !== LessonModel::STATUS_PUBLISHED
            || (int) $lesson['course_id'] !== (int) $course['id']) {
            return false;
        }

        if ((int) $lesson['is_preview'] === 1) {
            return true;
        }

        return $this->isEnrolledStudent($user, $course);
    }

    /**
     * @param array<string, mixed>|null $user
     * @param array<string, mixed>      $course
     */
    public function isEnrolledStudent(?array $user, array $course): bool
    {
        if ($user === null || $user['role'] !== UserModel::ROLE_STUDENT) {
            return false;
        }

        return EnrollmentModel::grantsAccess($this->enrollment((int) $user['id'], (int) $course['id']));
    }

    /**
     * Sections with their published lessons, in curriculum order.
     *
     * @return list<array<string, mixed>>
     */
    public function outline(int $courseId): array
    {
        return $this->curriculum->outline($courseId, true);
    }

    /**
     * @param list<array<string, mixed>> $outline
     *
     * @return list<array<string, mixed>> Lessons in curriculum order
     */
    public static function lessonSequence(array $outline): array
    {
        $sequence = [];

        foreach ($outline as $section) {
            foreach ($section['lessons'] as $lesson) {
                $sequence[] = $lesson;
            }
        }

        return $sequence;
    }

    /**
     * @param list<array<string, mixed>> $lessons Lessons in curriculum order
     *
     * @return array{completedIds: list<int>, completed: int, total: int, percent: int}
     */
    public function progress(int $userId, int $courseId, array $lessons): array
    {
        $lessonIds    = array_map('intval', array_column($lessons, 'id'));
        $completedIds = array_values(array_intersect($this->progress->completedLessonIds($userId, $courseId), $lessonIds));
        $total        = count($lessonIds);
        $completed    = count($completedIds);

        return [
            'completedIds' => $completedIds,
            'completed'    => $completed,
            'total'        => $total,
            'percent'      => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
        ];
    }

    /**
     * The lesson to continue with: the last one opened if it is still available,
     * otherwise the first lesson not yet completed, otherwise the first lesson.
     *
     * @param array<string, mixed>|null  $enrollment
     * @param list<array<string, mixed>> $lessons      Lessons in curriculum order
     * @param list<int>                  $completedIds
     *
     * @return array<string, mixed>|null
     */
    public function resumeLesson(?array $enrollment, array $lessons, array $completedIds): ?array
    {
        if ($lessons === []) {
            return null;
        }

        $lastId = (int) ($enrollment['last_lesson_id'] ?? 0);

        foreach ($lessons as $lesson) {
            if ((int) $lesson['id'] === $lastId) {
                return $lesson;
            }
        }

        foreach ($lessons as $lesson) {
            if (! in_array((int) $lesson['id'], $completedIds, true)) {
                return $lesson;
            }
        }

        return $lessons[0];
    }

    /**
     * Remembers the lesson a student opened so they can continue from it later.
     *
     * @param array<string, mixed> $enrollment
     */
    public function recordVisit(array $enrollment, int $lessonId): void
    {
        $this->enrollments->update((int) $enrollment['id'], [
            'last_lesson_id'   => $lessonId,
            'last_accessed_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $lesson A published lesson the student can access
     */
    public function setCompleted(int $userId, array $lesson, bool $completed): void
    {
        $saved = $completed
            ? $this->progress->markCompleted($userId, (int) $lesson['course_id'], (int) $lesson['id'])
            : $this->progress->markIncomplete($userId, (int) $lesson['id']);

        if (! $saved) {
            throw new RuntimeException('Lesson progress could not be saved: ' . implode(' ', $this->progress->errors()));
        }

        if ($completed) {
            Events::trigger('mgv.lesson.completed', [
                'user_id'   => $userId,
                'course_id' => (int) $lesson['course_id'],
                'lesson_id' => (int) $lesson['id'],
                'lesson'    => $lesson,
            ]);
        }
    }
}
