<?php

namespace App\Controllers\Admin;

use App\Services\CourseService;
use App\Services\CurriculumService;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Curriculum builder and section management.
 *
 * Several section forms share one page, so each posts a `form_key` that the
 * view uses to show validation errors next to the right form.
 */
class CurriculumController extends CourseAdminController
{
    private const SECTION_RULES = [
        'title'       => ['label' => 'Section title', 'rules' => 'required|string|min_length[2]|max_length[200]'],
        'description' => ['label' => 'Section description', 'rules' => 'permit_empty|string|max_length[1000]'],
    ];

    public function index(int $courseId): string
    {
        $course  = $this->findCourse($courseId);
        $outline = $this->curriculum()->outline($courseId);

        return $this->render('admin/courses/curriculum', [
            'pageTitle'        => $course['title'],
            'pageSubtitle'     => 'Build the curriculum with sections and lessons.',
            'outline'          => $outline,
            'publishedLessons' => $this->courses()->publishedLessonCount($courseId),
        ] + $this->courseContext($course, 'curriculum'));
    }

    public function createSection(int $courseId): RedirectResponse
    {
        $course  = $this->findCourse($courseId);
        $builder = url_to('admin.curriculum', $courseId);
        $data    = $this->sectionInput();

        if (! $this->validateData($data, self::SECTION_RULES)) {
            return $this->redirectWithInput($builder . '#add-section');
        }

        try {
            $sectionId = $this->curriculum()->createSection((int) $course['id'], $data);
        } catch (Throwable $e) {
            log_message('error', 'Creating section failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($builder . '#add-section', [], 'The section could not be added. Please try again.');
        }

        return redirect()->to($builder . '#section-' . $sectionId)->with('success', 'Section added.');
    }

    public function updateSection(int $courseId, int $sectionId): RedirectResponse
    {
        $course  = $this->findCourse($courseId);
        $section = $this->findSection($course, $sectionId);
        $target  = url_to('admin.curriculum', $courseId) . '#section-' . $sectionId;
        $data    = $this->sectionInput();

        if (! $this->validateData($data, self::SECTION_RULES)) {
            return $this->redirectWithInput($target);
        }

        try {
            $this->curriculum()->updateSection($section, $data);
        } catch (Throwable $e) {
            log_message('error', 'Updating section {id} failed: {message}', ['id' => $sectionId, 'message' => $e->getMessage()]);

            return $this->redirectWithInput($target, [], 'The section could not be saved. Please try again.');
        }

        return redirect()->to($target)->with('success', 'Section saved.');
    }

    public function moveSection(int $courseId, int $sectionId): RedirectResponse
    {
        $course  = $this->findCourse($courseId);
        $section = $this->findSection($course, $sectionId);
        $target  = url_to('admin.curriculum', $courseId) . '#section-' . $sectionId;

        try {
            $moved = $this->curriculum()->moveSection($section, $this->postString('direction'));
        } catch (Throwable $e) {
            log_message('error', 'Moving section {id} failed: {message}', ['id' => $sectionId, 'message' => $e->getMessage()]);

            return redirect()->to($target)->with('error', 'The section could not be moved. Please try again.');
        }

        return $moved
            ? redirect()->to($target)->with('success', 'Section order updated.')
            : redirect()->to($target)->with('info', 'The section is already at that end of the curriculum.');
    }

    public function deleteSection(int $courseId, int $sectionId): RedirectResponse
    {
        $course  = $this->findCourse($courseId);
        $section = $this->findSection($course, $sectionId);
        $builder = url_to('admin.curriculum', $courseId);

        try {
            $this->curriculum()->deleteSection($section);
        } catch (Throwable $e) {
            log_message('error', 'Deleting section {id} failed: {message}', ['id' => $sectionId, 'message' => $e->getMessage()]);

            return redirect()->to($builder)->with('error', 'The section could not be deleted. Please try again.');
        }

        $redirect = redirect()->to($builder)->with('success', sprintf('Section “%s” and its lessons were deleted.', $section['title']));

        if ($this->courses()->unpublishIfEmpty($courseId)) {
            $redirect->with('warning', 'The course was moved to draft because it no longer has any published lessons.');
        }

        return $redirect;
    }

    /**
     * @return array{title: string, description: string}
     */
    private function sectionInput(): array
    {
        return [
            'title'       => $this->postString('title'),
            'description' => $this->postString('description'),
        ];
    }

    private function curriculum(): CurriculumService
    {
        return service('curriculum');
    }

    private function courses(): CourseService
    {
        return service('courseManager');
    }
}
