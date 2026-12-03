<?php

namespace App\Controllers\Admin;

use App\Exceptions\CourseManagementException;
use App\Exceptions\UploadException;
use App\Libraries\UploadStorage;
use App\Models\CourseSectionModel;
use App\Models\LessonModel;
use App\Services\CourseService;
use App\Services\CurriculumService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

class LessonController extends CourseAdminController
{
    public function new(int $courseId): string|RedirectResponse
    {
        $course   = $this->findCourse($courseId);
        $sections = model(CourseSectionModel::class)->forCourse($courseId);

        if ($sections === []) {
            return redirect()->to(url_to('admin.curriculum', $courseId) . '#add-section')
                ->with('warning', 'Add a section before adding lessons.');
        }

        $requested = (int) $this->request->getGet('section');
        $sectionId = in_array($requested, array_map('intval', array_column($sections, 'id')), true)
            ? $requested
            : (int) $sections[0]['id'];

        return $this->render('admin/courses/lesson_form', [
            'pageTitle'    => 'New lesson',
            'pageSubtitle' => $course['title'],
            'lesson'       => null,
            'sections'     => $sections,
            'sectionId'    => $sectionId,
            'formAction'   => url_to('admin.lessons.create', $courseId),
            'pdfKb'        => $this->storage()->pdfMaxKb(),
            'hasFile'      => false,
        ] + $this->courseContext($course, 'curriculum'));
    }

    public function create(int $courseId): RedirectResponse
    {
        $course  = $this->findCourse($courseId);
        $formUrl = url_to('admin.lessons.new', $courseId) . '?section=' . (int) $this->postString('section_id');
        $data    = $this->lessonInput();
        $pdf     = $data['lesson_type'] === LessonModel::TYPE_PDF ? $this->submittedFile('attachment') : null;
        $errors  = $this->validateLesson($course, $data, $pdf, false);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $section = $this->findSection($course, (int) $data['section_id']);

        try {
            $this->curriculum()->createLesson($section, $this->lessonFields($data), $pdf);
        } catch (UploadException $e) {
            return $this->redirectWithInput($formUrl, ['attachment' => $e->getMessage()]);
        } catch (CourseManagementException $e) {
            return $this->redirectWithInput($formUrl, [], $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Creating lesson failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The lesson could not be saved. Please try again.');
        }

        return redirect()->to(url_to('admin.curriculum', $courseId) . '#section-' . (int) $section['id'])
            ->with('success', 'Lesson added.');
    }

    public function edit(int $courseId, int $lessonId): string
    {
        $course = $this->findCourse($courseId);
        $lesson = $this->findLesson($course, $lessonId);

        return $this->render('admin/courses/lesson_form', [
            'pageTitle'    => $lesson['title'],
            'pageSubtitle' => $course['title'],
            'lesson'       => $lesson,
            'sections'     => model(CourseSectionModel::class)->forCourse($courseId),
            'sectionId'    => (int) $lesson['section_id'],
            'formAction'   => url_to('admin.lessons.update', $courseId, $lessonId),
            'pdfKb'        => $this->storage()->pdfMaxKb(),
            'hasFile'      => $this->storage()->path(UploadStorage::LESSON_FILES, $lesson['attachment']) !== null,
        ] + $this->courseContext($course, 'curriculum'));
    }

    public function update(int $courseId, int $lessonId): RedirectResponse
    {
        $course  = $this->findCourse($courseId);
        $lesson  = $this->findLesson($course, $lessonId);
        $formUrl = url_to('admin.lessons.edit', $courseId, $lessonId);
        $data    = $this->lessonInput();
        $pdf     = $data['lesson_type'] === LessonModel::TYPE_PDF ? $this->submittedFile('attachment') : null;
        $hasFile = $this->storage()->path(UploadStorage::LESSON_FILES, $lesson['attachment']) !== null;
        $errors  = $this->validateLesson($course, $data, $pdf, $hasFile);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $section = $this->findSection($course, (int) $data['section_id']);

        try {
            $this->curriculum()->updateLesson($lesson, $section, $this->lessonFields($data), $pdf);
        } catch (UploadException $e) {
            return $this->redirectWithInput($formUrl, ['attachment' => $e->getMessage()]);
        } catch (CourseManagementException $e) {
            return $this->redirectWithInput($formUrl, [], $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Updating lesson {id} failed: {message}', ['id' => $lessonId, 'message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The lesson could not be saved. Please try again.');
        }

        $redirect = redirect()->to($formUrl)->with('success', 'Lesson saved.');

        if ($this->courses()->unpublishIfEmpty($courseId)) {
            $redirect->with('warning', 'The course was moved to draft because it no longer has any published lessons.');
        }

        return $redirect;
    }

    public function move(int $courseId, int $lessonId): RedirectResponse
    {
        $course = $this->findCourse($courseId);
        $lesson = $this->findLesson($course, $lessonId);
        $target = url_to('admin.curriculum', $courseId) . '#section-' . (int) $lesson['section_id'];

        try {
            $moved = $this->curriculum()->moveLesson($lesson, $this->postString('direction'));
        } catch (Throwable $e) {
            log_message('error', 'Moving lesson {id} failed: {message}', ['id' => $lessonId, 'message' => $e->getMessage()]);

            return redirect()->to($target)->with('error', 'The lesson could not be moved. Please try again.');
        }

        return $moved
            ? redirect()->to($target)->with('success', 'Lesson order updated.')
            : redirect()->to($target)->with('info', 'The lesson is already at that end of its section. Edit the lesson to move it to another section.');
    }

    public function delete(int $courseId, int $lessonId): RedirectResponse
    {
        $course = $this->findCourse($courseId);
        $lesson = $this->findLesson($course, $lessonId);
        $target = url_to('admin.curriculum', $courseId) . '#section-' . (int) $lesson['section_id'];

        try {
            $this->curriculum()->deleteLesson($lesson);
        } catch (Throwable $e) {
            log_message('error', 'Deleting lesson {id} failed: {message}', ['id' => $lessonId, 'message' => $e->getMessage()]);

            return redirect()->to($target)->with('error', 'The lesson could not be deleted. Please try again.');
        }

        $redirect = redirect()->to($target)->with('success', sprintf('Lesson “%s” was deleted.', $lesson['title']));

        if ($this->courses()->unpublishIfEmpty($courseId)) {
            $redirect->with('warning', 'The course was moved to draft because it no longer has any published lessons.');
        }

        return $redirect;
    }

    /**
     * Streams a lesson PDF to administrators for review and course preview.
     */
    public function file(int $courseId, int $lessonId): DownloadResponse
    {
        $course = $this->findCourse($courseId);
        $lesson = $this->findLesson($course, $lessonId);
        $path   = $this->storage()->path(UploadStorage::LESSON_FILES, $lesson['attachment']);

        if ($lesson['lesson_type'] !== LessonModel::TYPE_PDF || $path === null) {
            throw PageNotFoundException::forPageNotFound('Lesson file not found.');
        }

        return $this->inlineFile($path, $lesson['slug'] . '.pdf', 'application/pdf', 'private, no-store');
    }

    /**
     * @return array<string, string>
     */
    private function lessonInput(): array
    {
        $type = $this->postString('lesson_type');

        return [
            'title'            => $this->postString('title'),
            'section_id'       => $this->postString('section_id'),
            'lesson_type'      => $type,
            'content'          => $this->postString('content'),
            'video_url'        => $type === LessonModel::TYPE_VIDEO ? $this->postString('video_url') : '',
            'duration_minutes' => $this->postString('duration_minutes'),
            'is_preview'       => $this->postString('is_preview') === '1' ? '1' : '0',
            'status'           => $this->postString('status'),
        ];
    }

    /**
     * @param array<string, string> $data
     *
     * @return array<string, mixed> Fields accepted by CurriculumService
     */
    private function lessonFields(array $data): array
    {
        return [
            'title'       => $data['title'],
            'lesson_type' => $data['lesson_type'],
            'content'     => $data['content'],
            'video_url'   => $data['video_url'],
            'duration'    => (int) $data['duration_minutes'] * 60,
            'is_preview'  => (int) $data['is_preview'],
            'status'      => $data['status'],
        ];
    }

    /**
     * @param array<string, mixed>  $course
     * @param array<string, string> $data
     *
     * @return array<string, string> Field errors; empty when valid
     */
    private function validateLesson(array $course, array $data, ?UploadedFile $pdf, bool $hasExistingFile): array
    {
        $type  = $data['lesson_type'];
        $maxKb = $this->storage()->pdfMaxKb();

        if ($pdf !== null && $pdf->getError() !== UPLOAD_ERR_OK) {
            return ['attachment' => UploadStorage::describeError($pdf, 'PDF', $maxKb)];
        }

        $rules = [
            'title'       => ['label' => 'Lesson title', 'rules' => 'required|string|min_length[2]|max_length[200]'],
            'section_id'  => ['label' => 'Section', 'rules' => 'required|is_natural_no_zero'],
            'lesson_type' => [
                'label'  => 'Lesson type',
                'rules'  => 'required|in_list[text,video,pdf]',
                'errors' => ['in_list' => 'Choose text, video, or PDF.'],
            ],
            'content' => [
                'label'  => $type === LessonModel::TYPE_TEXT ? 'Lesson content' : 'Notes',
                'rules'  => ($type === LessonModel::TYPE_TEXT ? 'required' : 'permit_empty') . '|string|max_length[100000]',
            ],
            'duration_minutes' => [
                'label'  => 'Duration',
                'rules'  => 'permit_empty|is_natural|less_than_equal_to[1440]',
                'errors' => ['is_natural' => 'Enter the duration in whole minutes.'],
            ],
            'is_preview' => ['label' => 'Free preview', 'rules' => 'required|in_list[0,1]'],
            'status'     => [
                'label'  => 'Visibility',
                'rules'  => 'required|in_list[draft,published]',
                'errors' => ['in_list' => 'Choose draft or published.'],
            ],
        ];

        if ($type === LessonModel::TYPE_VIDEO) {
            $rules['video_url'] = ['label' => 'Video link', 'rules' => 'required|max_length[500]|supported_video_url'];
        }

        if ($pdf !== null) {
            $rules['attachment'] = [
                'label'  => 'PDF file',
                'rules'  => "mime_in[attachment,application/pdf]|ext_in[attachment,pdf]|max_size[attachment,{$maxKb}]",
                'errors' => [
                    'mime_in'  => 'The lesson file must be a PDF document.',
                    'ext_in'   => 'The lesson file must be a PDF document.',
                    'max_size' => 'The PDF must be ' . UploadStorage::formatKb($maxKb) . ' or smaller.',
                ],
            ];
        }

        $errors = $this->validateData($data, $rules) ? [] : $this->validator->getErrors();

        if (! isset($errors['section_id'])) {
            $belongs = model(CourseSectionModel::class)
                ->where('course_id', (int) $course['id'])
                ->where('id', (int) $data['section_id'])
                ->countAllResults() > 0;

            if (! $belongs) {
                $errors['section_id'] = 'Choose a section of this course.';
            }
        }

        if ($type === LessonModel::TYPE_PDF && $pdf === null && ! $hasExistingFile) {
            $errors['attachment'] = 'Upload a PDF file for this lesson.';
        }

        return $errors;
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
