<?php

namespace App\Controllers\Admin;

use App\Exceptions\CourseManagementException;
use App\Exceptions\UploadException;
use App\Libraries\UploadStorage;
use App\Libraries\VideoEmbed;
use App\Models\CourseModel;
use App\Models\LessonModel;
use App\Services\CourseService;
use App\Services\CurriculumService;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

class CourseController extends CourseAdminController
{
    private const STATUS_MESSAGES = [
        CourseModel::STATUS_PUBLISHED => 'Course published.',
        CourseModel::STATUS_DRAFT     => 'Course moved to draft. It is hidden from students.',
        CourseModel::STATUS_ARCHIVED  => 'Course archived. It is hidden from students; existing enrollments and orders are kept.',
    ];

    public function index(): string
    {
        $search = mb_substr(trim((string) $this->request->getGet('q')), 0, 100);
        $status = (string) $this->request->getGet('status');
        $status = in_array($status, CourseModel::STATUSES, true) ? $status : '';

        $courses    = model(CourseModel::class);
        $counts     = $courses->statusCounts();
        $perPage    = 20;
        $rows       = $courses->adminListing($search, $status)->paginate($perPage);
        $pageOffset = max(0, ($courses->pager->getCurrentPage() - 1) * $perPage);

        return $this->render('admin/courses/index', [
            'pageTitle'    => 'Courses',
            'pageSubtitle' => 'Create, organize, reorder, and publish your courses.',
            'activeNav'    => 'courses',
            'courses'      => $rows,
            'pager'        => $courses->pager,
            'search'       => $search,
            'status'       => $status,
            'counts'                  => $counts,
            'canReorder'              => $search === '' && $status === '',
            'pageOffset'              => $pageOffset,
            'catalogShowTestimonials' => $this->settings->get('courses_show_testimonials', '1') === '1',
        ]);
    }

    public function catalogTestimonials(): RedirectResponse
    {
        $show = $this->postString('courses_show_testimonials') === '1' ? '1' : '0';

        $this->settings->save(['courses_show_testimonials' => $show]);

        return redirect()->to(url_to('admin.courses'))->with(
            'success',
            $show === '1'
                ? 'Testimonials will be shown on the courses catalog page.'
                : 'Testimonials are now hidden on the courses catalog page.'
        );
    }

    public function move(int $courseId): RedirectResponse
    {
        $this->findCourse($courseId);

        $direction = $this->postString('direction');

        if (! in_array($direction, ['up', 'down'], true)) {
            return redirect()->to(url_to('admin.courses'))->with('error', 'Choose a valid direction.');
        }

        try {
            $moved = model(CourseModel::class)->move($courseId, $direction);
        } catch (Throwable $e) {
            log_message('error', 'Moving course {id} failed: {message}', ['id' => $courseId, 'message' => $e->getMessage()]);

            return redirect()->to(url_to('admin.courses'))->with('error', 'The course could not be moved. Please try again.');
        }

        return $moved
            ? redirect()->to(url_to('admin.courses'))->with('success', 'Course order updated.')
            : redirect()->to(url_to('admin.courses'))->with('info', 'The course is already at that end of the list.');
    }

    public function new(): string
    {
        $checkoutMode  = $this->settings->checkoutMode();
        $defaultAccess = $this->settings->defaultCourseAccess();

        if ($checkoutMode === \App\Services\SettingsService::CHECKOUT_MODE_EXTERNAL && $defaultAccess === CourseModel::ACCESS_PAID) {
            $defaultAccess = CourseModel::ACCESS_EXTERNAL;
        } elseif ($checkoutMode === \App\Services\SettingsService::CHECKOUT_MODE_GATEWAY && $defaultAccess === CourseModel::ACCESS_EXTERNAL) {
            $defaultAccess = CourseModel::ACCESS_FREE;
        }

        return $this->render('admin/courses/form', [
            'pageTitle'         => 'New course',
            'pageSubtitle'      => 'Courses start as drafts. Publish when ready.',
            'activeNav'         => 'courses',
            'course'            => null,
            'formAction'        => url_to('admin.courses.create'),
            'thumbnailKb'       => $this->storage()->thumbnailMaxKb(),
            'defaultAccessType' => $defaultAccess,
        ]);
    }

    public function create(): RedirectResponse
    {
        $formUrl   = url_to('admin.courses.new');
        $data      = $this->courseInput();
        $thumbnail = $this->submittedFile('thumbnail');
        $errors    = $this->validateCourse($data, null, $thumbnail);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        try {
            $courseId = $this->courses()->create($data, (int) $this->auth->id(), $thumbnail);
        } catch (UploadException $e) {
            return $this->redirectWithInput($formUrl, ['thumbnail' => $e->getMessage()]);
        } catch (Throwable $e) {
            log_message('error', 'Creating course failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The course could not be saved. Please try again.');
        }

        if ($data['access_type'] === CourseModel::ACCESS_EXTERNAL) {
            return redirect()->to(url_to('admin.courses.edit', $courseId))
                ->with('success', 'Course created as a draft. Review details or publish when ready.');
        }

        return redirect()->to(url_to('admin.curriculum', $courseId))
            ->with('success', 'Course created as a draft. Add sections and lessons to build the curriculum.');
    }

    public function edit(int $courseId): string
    {
        $course = $this->findCourse($courseId);

        return $this->render('admin/courses/form', [
            'pageTitle'    => $course['title'],
            'pageSubtitle' => 'Course details, pricing, and visibility.',
            'formAction'   => url_to('admin.courses.update', $courseId),
            'thumbnailKb'  => $this->storage()->thumbnailMaxKb(),
            'canDelete'    => ! model(CourseModel::class)->hasEnrollmentsOrOrders($courseId),
            'publishedLessons' => $this->courses()->publishedLessonCount($courseId),
        ] + $this->courseContext($course, 'details'));
    }

    public function update(int $courseId): RedirectResponse
    {
        $course    = $this->findCourse($courseId);
        $formUrl   = url_to('admin.courses.edit', $courseId);
        $data      = $this->courseInput();
        $thumbnail = $this->submittedFile('thumbnail');
        $errors    = $this->validateCourse($data, $courseId, $thumbnail);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        if ($course['status'] === CourseModel::STATUS_PUBLISHED && $data['access_type'] === CourseModel::ACCESS_PAID
            && (float) $data['price'] <= 0) {
            return $this->redirectWithInput($formUrl, ['price' => 'A published paid course needs a price above zero.']);
        }

        try {
            $this->courses()->update($course, $data, $thumbnail, $this->postString('remove_thumbnail') === '1');
        } catch (UploadException $e) {
            return $this->redirectWithInput($formUrl, ['thumbnail' => $e->getMessage()]);
        } catch (Throwable $e) {
            log_message('error', 'Updating course {id} failed: {message}', ['id' => $courseId, 'message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The course could not be saved. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Course details saved.');
    }

    public function updateStatus(int $courseId): RedirectResponse
    {
        $course = $this->findCourse($courseId);
        $status = $this->postString('status');
        $target = match ($this->postString('return_to')) {
            'curriculum' => url_to('admin.curriculum', $courseId),
            'preview'    => url_to('admin.courses.preview', $courseId),
            default      => url_to('admin.courses.edit', $courseId),
        };

        if (! isset(self::STATUS_MESSAGES[$status])) {
            return redirect()->to($target)->with('error', 'Choose a valid course status.');
        }

        try {
            $this->courses()->changeStatus($course, $status);
        } catch (CourseManagementException $e) {
            return redirect()->to($target)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Changing course {id} status failed: {message}', ['id' => $courseId, 'message' => $e->getMessage()]);

            return redirect()->to($target)->with('error', 'The course status could not be changed. Please try again.');
        }

        return redirect()->to($target)->with('success', self::STATUS_MESSAGES[$status]);
    }

    public function delete(int $courseId): RedirectResponse
    {
        $course = $this->findCourse($courseId);

        if ($this->postString('confirm_title') !== $course['title']) {
            return redirect()->to(url_to('admin.courses.edit', $courseId))
                ->with('error', 'Type the exact course title to confirm deletion.');
        }

        try {
            $this->courses()->delete($course);
        } catch (CourseManagementException $e) {
            return redirect()->to(url_to('admin.courses.edit', $courseId))->with('error', $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Deleting course {id} failed: {message}', ['id' => $courseId, 'message' => $e->getMessage()]);

            return redirect()->to(url_to('admin.courses.edit', $courseId))
                ->with('error', 'The course could not be deleted. Please try again.');
        }

        return redirect()->to(url_to('admin.courses'))->with('success', sprintf('“%s” was deleted.', $course['title']));
    }

    public function preview(int $courseId): string
    {
        $course  = $this->findCourse($courseId);
        $outline = $this->curriculum()->outline($courseId, true);

        return $this->render('admin/courses/preview', [
            'pageTitle'      => 'Preview: ' . $course['title'],
            'outline'        => $outline,
            'lessonCount'    => array_sum(array_map(static fn (array $s): int => count($s['lessons']), $outline)),
            'totalDuration'  => array_sum(array_map(static fn (array $s): int => (int) array_sum(array_column($s['lessons'], 'duration')), $outline)),
            'hiddenLessons'  => model(LessonModel::class)->where('course_id', $courseId)->where('status', LessonModel::STATUS_DRAFT)->countAllResults(),
            'effectivePrice' => model(CourseModel::class)->effectivePrice($course),
        ] + $this->courseContext($course, 'preview'));
    }

    public function previewLesson(int $courseId, int $lessonId): string
    {
        $course  = $this->findCourse($courseId);
        $lesson  = $this->findLesson($course, $lessonId);
        $outline = $this->curriculum()->outline($courseId, true);

        $sequence = [];

        foreach ($outline as $section) {
            foreach ($section['lessons'] as $item) {
                $sequence[] = $item;
            }
        }

        $position = array_search((int) $lesson['id'], array_map('intval', array_column($sequence, 'id')), true);

        return $this->render('admin/courses/preview_lesson', [
            'pageTitle' => 'Preview: ' . $lesson['title'],
            'lesson'    => $lesson,
            'outline'   => $outline,
            'video'     => $lesson['lesson_type'] === LessonModel::TYPE_VIDEO ? VideoEmbed::parse($lesson['video_url']) : null,
            'fileUrl'   => $lesson['lesson_type'] === LessonModel::TYPE_PDF && $this->storage()->path(UploadStorage::LESSON_FILES, $lesson['attachment']) !== null
                ? url_to('admin.lessons.file', $courseId, $lessonId)
                : null,
            'previous'  => $position !== false && $position > 0 ? $sequence[$position - 1] : null,
            'next'      => $position !== false && isset($sequence[$position + 1]) ? $sequence[$position + 1] : null,
        ] + $this->courseContext($course, 'preview'));
    }

    /**
     * @return array<string, string>
     */
    private function courseInput(): array
    {
        helper('text');

        $slug = $this->postString('slug');

        return [
            'title'                => $this->postString('title'),
            'slug'                 => $slug === '' ? '' : url_title(convert_accented_characters($slug), '-', true),
            'short_description'    => $this->postString('short_description'),
            'description'          => $this->postString('description'),
            'access_type'          => $this->postString('access_type'),
            'price'                => $this->postString('price'),
            'sale_price'           => $this->postString('sale_price'),
            'external_url'         => $this->postString('external_url'),
            'external_button_text' => $this->postString('external_button_text'),
            'external_new_tab'     => $this->postString('external_new_tab') === '0' ? '0' : '1',
            'is_featured'          => $this->postString('is_featured') === '1' ? '1' : '0',
            'show_testimonials'    => $this->request->getPost('show_testimonials') === null
                ? '1'
                : ($this->postString('show_testimonials') === '1' ? '1' : '0'),
        ];
    }

    /**
     * @param array<string, string> $data
     *
     * @return array<string, string> Field errors; empty when valid
     */
    private function validateCourse(array $data, ?int $courseId, ?UploadedFile $thumbnail): array
    {
        $maxKb = $this->storage()->thumbnailMaxKb();

        if ($thumbnail !== null && $thumbnail->getError() !== UPLOAD_ERR_OK) {
            return ['thumbnail' => UploadStorage::describeError($thumbnail, 'thumbnail', $maxKb)];
        }

        $unique = $courseId === null ? 'is_unique[courses.slug]' : "is_unique[courses.slug,id,{$courseId}]";
        $rules  = [
            'title' => ['label' => 'Title', 'rules' => 'required|string|min_length[3]|max_length[200]'],
            'slug'  => [
                'label'  => 'URL slug',
                'rules'  => 'permit_empty|min_length[2]|max_length[200]|regex_match[/^[a-z0-9]+(?:-[a-z0-9]+)*$/]|' . $unique,
                'errors' => [
                    'regex_match' => 'Use lowercase letters, numbers, and single hyphens only.',
                    'is_unique'   => 'Another course already uses this URL slug.',
                ],
            ],
            'short_description' => ['label' => 'Short description', 'rules' => 'permit_empty|string|max_length[500]'],
            'description'       => ['label' => 'Full description', 'rules' => 'permit_empty|string|max_length[20000]'],
            'access_type'       => [
                'label'  => 'Access',
                'rules'  => 'required|in_list[free,paid,external]',
                'errors' => ['in_list' => 'Choose free, paid, or external link access.'],
            ],
        ];

        if ($data['access_type'] === CourseModel::ACCESS_PAID) {
            $rules['price']      = ['label' => 'Price', 'rules' => 'required|decimal|greater_than[0]|less_than_equal_to[999999.99]'];
            $rules['sale_price'] = ['label' => 'Sale price', 'rules' => 'permit_empty|decimal|greater_than[0]|less_than_equal_to[999999.99]'];
        } elseif ($data['access_type'] === CourseModel::ACCESS_EXTERNAL) {
            $rules['external_url'] = [
                'label'  => 'Payment or affiliate link',
                'rules'  => 'required|max_length[500]|valid_url_strict[http,https]',
                'errors' => [
                    'required'         => 'Enter the payment or affiliate link URL.',
                    'valid_url_strict' => 'Enter a valid http:// or https:// URL.',
                ],
            ];
            $rules['external_button_text'] = ['label' => 'Button label', 'rules' => 'permit_empty|string|max_length[80]'];
            $rules['external_new_tab']     = ['label' => 'Open in new tab', 'rules' => 'required|in_list[0,1]'];
            $rules['price']                = ['label' => 'Price', 'rules' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[999999.99]'];
            $rules['sale_price']           = ['label' => 'Sale price', 'rules' => 'permit_empty|decimal|greater_than[0]|less_than_equal_to[999999.99]'];
        }

        if ($thumbnail !== null) {
            $imageError  = 'The thumbnail must be a JPG, PNG, or WebP image.';
            $dimension   = $this->storage()->thumbnailMaxDimension();
            $rules['thumbnail'] = [
                'label'  => 'Thumbnail',
                'rules'  => "is_image[thumbnail]|mime_in[thumbnail,image/jpeg,image/png,image/webp]|ext_in[thumbnail,jpg,jpeg,png,webp]|max_size[thumbnail,{$maxKb}]|max_dims[thumbnail,{$dimension},{$dimension}]",
                'errors' => [
                    'is_image' => $imageError,
                    'mime_in'  => $imageError,
                    'ext_in'   => $imageError,
                    'max_size' => 'The thumbnail must be ' . UploadStorage::formatKb($maxKb) . ' or smaller.',
                    'max_dims' => "The thumbnail must be at most {$dimension}×{$dimension} pixels.",
                ],
            ];
        }

        $errors = $this->validateData($data, $rules) ? [] : $this->validator->getErrors();

        if ($data['access_type'] === CourseModel::ACCESS_PAID && ! isset($errors['price']) && ! isset($errors['sale_price'])
            && $data['sale_price'] !== '' && (float) $data['sale_price'] >= (float) $data['price']) {
            $errors['sale_price'] = 'The sale price must be lower than the regular price.';
        }

        if ($data['access_type'] === CourseModel::ACCESS_EXTERNAL && ! isset($errors['price']) && ! isset($errors['sale_price'])
            && $data['sale_price'] !== '') {
            if ($data['price'] === '' || (float) $data['price'] <= 0) {
                $errors['sale_price'] = 'Set a regular price before adding a sale price.';
            } elseif ((float) $data['sale_price'] >= (float) $data['price']) {
                $errors['sale_price'] = 'The sale price must be lower than the regular price.';
            }
        }

        return $errors;
    }

    private function courses(): CourseService
    {
        return service('courseManager');
    }

    private function curriculum(): CurriculumService
    {
        return service('curriculum');
    }
}
