<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\EnrollmentModel;

class CourseController extends BaseController
{
    private const FILTERS = ['all', 'in-progress', 'completed'];

    public function index(): string
    {
        $filter = (string) $this->request->getGet('filter');
        $filter = in_array($filter, self::FILTERS, true) ? $filter : 'all';

        $enrollments = model(EnrollmentModel::class)->forStudentWithProgress((int) $this->auth->id());
        $isFinished  = static fn (array $row): bool => $row['total_lessons'] > 0 && $row['progress_percent'] >= 100;

        $counts = [
            'all'         => count($enrollments),
            'in-progress' => count(array_filter($enrollments, static fn (array $row): bool => ! $isFinished($row))),
            'completed'   => count(array_filter($enrollments, $isFinished)),
        ];

        $visible = match ($filter) {
            'in-progress' => array_filter($enrollments, static fn (array $row): bool => ! $isFinished($row)),
            'completed'   => array_filter($enrollments, $isFinished),
            default       => $enrollments,
        };

        return $this->render('student/courses/index', [
            'pageTitle'    => 'My Courses',
            'pageSubtitle' => 'Courses you are enrolled in and your progress.',
            'activeNav'    => 'courses',
            'enrollments'  => array_values($visible),
            'filter'       => $filter,
            'counts'       => $counts,
        ]);
    }
}
