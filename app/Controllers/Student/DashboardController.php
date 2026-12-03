<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\EnrollmentModel;
use App\Services\LearningService;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $userId      = (int) $this->auth->id();
        $enrollments = model(EnrollmentModel::class)->forStudentWithProgress($userId);

        $accessible = array_filter(
            $enrollments,
            static fn (array $row): bool => in_array($row['status'], EnrollmentModel::ACCESS_STATUSES, true)
        );

        $completedLessons = array_sum(array_column($accessible, 'completed_lessons'));
        $totalLessons     = array_sum(array_column($accessible, 'total_lessons'));

        return $this->render('student/dashboard', [
            'pageTitle'    => 'Dashboard',
            'pageSubtitle' => 'Your learning at a glance.',
            'activeNav'    => 'dashboard',
            'stats'        => [
                'courses'           => count($accessible),
                'completed_courses' => count(array_filter($accessible, static fn (array $row): bool => $row['total_lessons'] > 0 && $row['progress_percent'] === 100)),
                'completed_lessons' => $completedLessons,
                'overall_progress'  => $totalLessons > 0 ? (int) round(($completedLessons / $totalLessons) * 100) : 0,
            ],
            'continue'      => $this->continueLearning($userId, $enrollments),
            'recentCourses' => array_slice($enrollments, 0, 3),
        ]);
    }

    /**
     * The most recently studied course that still has lessons to finish (or,
     * failing that, the most recent course), with the lesson to resume.
     *
     * @param list<array<string, mixed>> $enrollments Most recently studied first
     *
     * @return array{enrollment: array<string, mixed>, lesson: array<string, mixed>}|null
     */
    private function continueLearning(int $userId, array $enrollments): ?array
    {
        $candidates = array_values(array_filter($enrollments, static fn (array $row): bool => $row['can_learn'] && $row['total_lessons'] > 0));

        if ($candidates === []) {
            return null;
        }

        $unfinished = array_values(array_filter($candidates, static fn (array $row): bool => $row['progress_percent'] < 100));
        $chosen     = $unfinished[0] ?? $candidates[0];
        $learning   = service('learning');
        $lessons    = LearningService::lessonSequence($learning->outline((int) $chosen['course_id']));
        $progress   = $learning->progress($userId, (int) $chosen['course_id'], $lessons);
        $lesson     = $learning->resumeLesson($chosen, $lessons, $progress['completedIds']);

        return $lesson === null ? null : ['enrollment' => $chosen, 'lesson' => $lesson];
    }
}
