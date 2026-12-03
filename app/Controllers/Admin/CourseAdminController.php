<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\UploadStorage;
use App\Models\CourseModel;
use App\Models\CourseSectionModel;
use App\Models\LessonModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Shared lookups and helpers for the course management controllers.
 *
 * Every nested record is loaded through its parent course so IDs from one
 * course can never be used to read or change another course's content.
 */
abstract class CourseAdminController extends BaseController
{
    /**
     * @return array<string, mixed>
     */
    protected function findCourse(int $courseId): array
    {
        $course = model(CourseModel::class)->find($courseId);

        if ($course === null) {
            throw PageNotFoundException::forPageNotFound('Course not found.');
        }

        return $course;
    }

    /**
     * @param array<string, mixed> $course
     *
     * @return array<string, mixed>
     */
    protected function findSection(array $course, int $sectionId): array
    {
        $section = model(CourseSectionModel::class)
            ->where('course_id', (int) $course['id'])
            ->find($sectionId);

        if ($section === null) {
            throw PageNotFoundException::forPageNotFound('Section not found.');
        }

        return $section;
    }

    /**
     * @param array<string, mixed> $course
     *
     * @return array<string, mixed>
     */
    protected function findLesson(array $course, int $lessonId): array
    {
        $lesson = model(LessonModel::class)
            ->where('course_id', (int) $course['id'])
            ->find($lessonId);

        if ($lesson === null) {
            throw PageNotFoundException::forPageNotFound('Lesson not found.');
        }

        return $lesson;
    }

    /**
     * A trimmed POST string; arrays and other non-string input become ''.
     */
    protected function postString(string $key): string
    {
        $value = $this->request->getPost($key);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * The uploaded file for a field, or null when nothing was selected.
     */
    protected function submittedFile(string $field): ?UploadedFile
    {
        $file = $this->request->getFile($field);

        if (! $file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $file;
    }

    protected function storage(): UploadStorage
    {
        return service('uploadStorage');
    }

    /**
     * Shared view data for pages inside a course (header, tabs, status actions).
     *
     * @param array<string, mixed> $course
     *
     * @return array<string, mixed>
     */
    protected function courseContext(array $course, string $tab): array
    {
        return [
            'activeNav' => 'courses',
            'course'    => $course,
            'courseTab' => $tab,
        ];
    }
}
