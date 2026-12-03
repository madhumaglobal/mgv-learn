<?php

namespace Tests\Support;

use App\Models\CourseModel;
use App\Models\CourseSectionModel;
use App\Models\LessonModel;
use App\Models\UserModel;

/**
 * Database fixtures for course management tests.
 */
trait CourseFixtures
{
    /**
     * @return array<string, mixed>
     */
    protected function createAdmin(): array
    {
        return $this->createUser([
            'name'  => 'Course Admin',
            'email' => 'admin' . bin2hex(random_bytes(3)) . '@example.com',
            'role'  => UserModel::ROLE_ADMIN,
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    protected function createCourse(array $admin, array $overrides = []): array
    {
        $courses = model(CourseModel::class);
        $suffix  = bin2hex(random_bytes(3));

        $id = $courses->insert(array_merge([
            'title'       => 'Course ' . $suffix,
            'slug'        => 'course-' . $suffix,
            'price'       => '0.00',
            'access_type' => CourseModel::ACCESS_FREE,
            'status'      => CourseModel::STATUS_DRAFT,
            'created_by'  => $admin['id'],
        ], $overrides), true);

        $this->assertIsInt($id, implode(' ', $courses->errors()));

        return $courses->find($id);
    }

    /**
     * @return array<string, mixed>
     */
    protected function createSection(array $course, string $title = 'Section', ?int $sortOrder = null): array
    {
        $sections = model(CourseSectionModel::class);
        $sortOrder ??= $sections->where('course_id', $course['id'])->countAllResults() + 1;

        $id = $sections->insert([
            'course_id'  => $course['id'],
            'title'      => $title,
            'sort_order' => $sortOrder,
        ], true);

        return $sections->find($id);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    protected function createLesson(array $section, array $overrides = []): array
    {
        $lessons = model(LessonModel::class);
        $suffix  = bin2hex(random_bytes(3));

        $id = $lessons->insert(array_merge([
            'course_id'   => $section['course_id'],
            'section_id'  => $section['id'],
            'title'       => 'Lesson ' . $suffix,
            'slug'        => 'lesson-' . $suffix,
            'lesson_type' => LessonModel::TYPE_TEXT,
            'content'     => 'Lesson body.',
            'duration'    => 0,
            'sort_order'  => $lessons->where('section_id', $section['id'])->countAllResults() + 1,
            'is_preview'  => 0,
            'status'      => LessonModel::STATUS_PUBLISHED,
        ], $overrides), true);

        $this->assertIsInt($id, implode(' ', $lessons->errors()));

        return $lessons->find($id);
    }

    /**
     * @return list<int> Lesson IDs of a section in sort order
     */
    protected function lessonOrder(int $sectionId): array
    {
        return array_map('intval', array_column(model(LessonModel::class)->forSection($sectionId), 'id'));
    }

    /**
     * @return list<int> Section IDs of a course in sort order
     */
    protected function sectionOrder(int $courseId): array
    {
        return array_map('intval', array_column(model(CourseSectionModel::class)->forCourse($courseId), 'id'));
    }
}
