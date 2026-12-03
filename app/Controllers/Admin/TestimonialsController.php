<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\UploadException;
use App\Libraries\UploadStorage;
use App\Libraries\VideoEmbed;
use App\Models\TestimonialModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Admin → Testimonials: manage image and video testimonials shown before the
 * footer on all public website pages.
 */
class TestimonialsController extends BaseController
{
    public function index(): string
    {
        return $this->render('admin/testimonials/index', [
            'pageTitle'       => 'Testimonials',
            'pageSubtitle'    => 'Manage image and video testimonials shown before the footer on all public pages.',
            'activeNav'       => 'testimonials',
            'items'           => model(TestimonialModel::class)->adminListing(),
            'sectionSettings' => [
                'testimonials_eyebrow'   => (string) $this->settings->get('testimonials_eyebrow', 'Learner stories'),
                'testimonials_heading'   => (string) $this->settings->get('testimonials_heading', 'What our learners say'),
                'testimonials_subtitle'  => (string) $this->settings->get('testimonials_subtitle', 'Real feedback and outcomes from people learning with us.'),
                'testimonials_load_mode' => $this->settings->testimonialsLoadMode(),
            ],
        ]);
    }

    public function updateSection(): RedirectResponse
    {
        $formUrl = url_to('admin.testimonials');
        $postedMode = (string) $this->request->getPost('testimonials_load_mode');
        $post       = [
            'testimonials_eyebrow'   => $this->postString('testimonials_eyebrow'),
            'testimonials_heading'   => $this->postString('testimonials_heading'),
            'testimonials_subtitle'  => trim(str_replace(["\r\n", "\r"], "\n", (string) ($this->request->getPost('testimonials_subtitle') ?? ''))),
            'testimonials_load_mode' => in_array($postedMode, ['button', 'scroll'], true)
                ? $postedMode
                : $this->settings->testimonialsLoadMode(),
        ];

        $rules = [
            'testimonials_eyebrow'   => ['label' => 'Section label', 'rules' => 'permit_empty|string|max_length[80]|regex_match[/^[^\n]*$/]'],
            'testimonials_heading'   => ['label' => 'Section heading', 'rules' => 'required|string|max_length[140]|regex_match[/^[^\n]*$/]'],
            'testimonials_subtitle'  => ['label' => 'Section text', 'rules' => 'permit_empty|string|max_length[300]'],
            'testimonials_load_mode' => ['label' => 'Loading style', 'rules' => 'required|in_list[button,scroll]'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl, $this->validator->getErrors());
        }

        try {
            $this->settings->save($this->validator->getValidated());
        } catch (Throwable $e) {
            log_message('error', 'Saving testimonials section heading failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'Section heading could not be saved. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Testimonials section saved.');
    }

    public function new(): string
    {
        return $this->render('admin/testimonials/form', [
            'pageTitle'    => 'New testimonial',
            'pageSubtitle' => 'Add an image or video. Name, rating, and written details are optional.',
            'activeNav'    => 'testimonials',
            'item'         => null,
            'formAction'   => url_to('admin.testimonials.create'),
            'imageMaxKb'   => service('uploadStorage')->thumbnailMaxKb(),
            'videoMaxKb'   => service('uploadStorage')->testimonialVideoMaxKb(),
        ]);
    }

    public function create(): RedirectResponse
    {
        $formUrl = url_to('admin.testimonials.new');
        $data      = $this->testimonialInput();
        $image     = $this->submittedFile('image');
        $videoFile = $this->submittedFile('video_file');
        $errors    = $this->validateTestimonial($data, $image, $videoFile, null);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $storage  = service('uploadStorage');
        $newImage = null;
        $newVideo = null;
        $failedOn = 'image';

        try {
            if ($image !== null) {
                $newImage = $storage->storeSiteImage($image);
            }

            $failedOn = 'video_file';

            if ($this->usesUploadedVideo($data) && $videoFile !== null) {
                $newVideo = $storage->storeTestimonialVideo($videoFile);
            }
        } catch (UploadException $e) {
            if ($newImage !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newImage);
            }

            if ($newVideo !== null) {
                $storage->delete(UploadStorage::TESTIMONIAL_VIDEOS, $newVideo);
            }

            return $this->redirectWithInput($formUrl, [$failedOn => $e->getMessage()]);
        }

        $model = model(TestimonialModel::class);
        $row   = $this->buildRow($data, $newImage, null, false, $newVideo, null, false);
        $row['sort_order'] = $model->nextSortOrder();

        try {
            $id = $model->insert($row, true);
        } catch (Throwable $e) {
            if ($newImage !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newImage);
            }

            if ($newVideo !== null) {
                $storage->delete(UploadStorage::TESTIMONIAL_VIDEOS, $newVideo);
            }

            log_message('error', 'Creating testimonial failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The testimonial could not be saved. Please try again.');
        }

        return redirect()->to(url_to('admin.testimonials.edit', (int) $id))
            ->with('success', 'Testimonial saved.');
    }

    public function edit(int $id): string
    {
        $item = $this->findTestimonial($id);

        return $this->render('admin/testimonials/form', [
            'pageTitle'    => trim((string) ($item['author_name'] ?? '')) !== '' ? (string) $item['author_name'] : 'Edit testimonial',
            'pageSubtitle' => 'Edit testimonial media, orientation, and details.',
            'activeNav'    => 'testimonials',
            'item'         => $item,
            'formAction'   => url_to('admin.testimonials.update', $id),
            'imageMaxKb'   => service('uploadStorage')->thumbnailMaxKb(),
            'videoMaxKb'   => service('uploadStorage')->testimonialVideoMaxKb(),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $item    = $this->findTestimonial($id);
        $formUrl = url_to('admin.testimonials.edit', $id);
        $data        = $this->testimonialInput();
        $image       = $this->submittedFile('image');
        $videoFile   = $this->submittedFile('video_file');
        $remove      = $this->postString('remove_image') === '1';
        $removeVideo = $this->postString('remove_video') === '1';
        $errors      = $this->validateTestimonial($data, $image, $videoFile, $item, $remove, $removeVideo);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $storage   = service('uploadStorage');
        $oldImage  = $item['image'] ?? null;
        $oldVideo  = $item['video_file'] ?? null;
        $newImage  = null;
        $newVideo  = null;
        $failedOn  = 'image';

        try {
            if ($image !== null) {
                $newImage = $storage->storeSiteImage($image);
            }

            $failedOn = 'video_file';

            if ($this->usesUploadedVideo($data) && $videoFile !== null) {
                $newVideo = $storage->storeTestimonialVideo($videoFile);
            }
        } catch (UploadException $e) {
            if ($newImage !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newImage);
            }

            if ($newVideo !== null) {
                $storage->delete(UploadStorage::TESTIMONIAL_VIDEOS, $newVideo);
            }

            return $this->redirectWithInput($formUrl, [$failedOn => $e->getMessage()]);
        }

        $row = $this->buildRow($data, $newImage, $oldImage, $remove, $newVideo, $oldVideo, $removeVideo);

        try {
            model(TestimonialModel::class)->update($id, $row);
        } catch (Throwable $e) {
            if ($newImage !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newImage);
            }

            if ($newVideo !== null) {
                $storage->delete(UploadStorage::TESTIMONIAL_VIDEOS, $newVideo);
            }

            log_message('error', 'Updating testimonial {id} failed: {message}', ['id' => $id, 'message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The testimonial could not be saved. Please try again.');
        }

        if ($oldImage !== null && $oldImage !== '' && ($newImage !== null || $remove)) {
            $storage->delete(UploadStorage::SITE_BRANDING, $oldImage);
        }

        $keptVideo = $row['video_file'] ?? null;

        if ($oldVideo !== null && $oldVideo !== '' && $oldVideo !== $keptVideo) {
            $storage->delete(UploadStorage::TESTIMONIAL_VIDEOS, (string) $oldVideo);
        }

        return redirect()->to($formUrl)->with('success', 'Testimonial saved.');
    }

    public function move(int $id): RedirectResponse
    {
        $this->findTestimonial($id);
        $direction = $this->postString('direction');

        if (! in_array($direction, ['up', 'down'], true)) {
            return redirect()->to(url_to('admin.testimonials'))->with('error', 'Choose a valid direction.');
        }

        $moved = model(TestimonialModel::class)->move($id, $direction);

        return $moved
            ? redirect()->to(url_to('admin.testimonials'))->with('success', 'Testimonial order updated.')
            : redirect()->to(url_to('admin.testimonials'))->with('info', 'The testimonial is already at that end of the list.');
    }

    public function delete(int $id): RedirectResponse
    {
        $item = $this->findTestimonial($id);

        model(TestimonialModel::class)->delete($id);

        if (! empty($item['image'])) {
            service('uploadStorage')->delete(UploadStorage::SITE_BRANDING, (string) $item['image']);
        }

        if (! empty($item['video_file'])) {
            service('uploadStorage')->delete(UploadStorage::TESTIMONIAL_VIDEOS, (string) $item['video_file']);
        }

        $name = trim((string) ($item['author_name'] ?? ''));

        return redirect()->to(url_to('admin.testimonials'))
            ->with('success', $name !== '' ? sprintf('Testimonial from “%s” was deleted.', $name) : 'Testimonial was deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function findTestimonial(int $id): array
    {
        $item = model(TestimonialModel::class)->find($id);

        if ($item === null) {
            throw PageNotFoundException::forPageNotFound('Testimonial not found.');
        }

        return $item;
    }

    /**
     * @return array<string, string>
     */
    private function testimonialInput(): array
    {
        return [
            'author_name'       => $this->postString('author_name'),
            'author_role'       => $this->postString('author_role'),
            'course_name'       => $this->postString('course_name'),
            'rating'            => $this->postString('rating'),
            'quote'             => trim(str_replace(["\r\n", "\r"], "\n", (string) ($this->request->getPost('quote') ?? ''))),
            'media_type'        => $this->postString('media_type'),
            'video_source'      => $this->postString('video_source') === 'upload' ? 'upload' : 'link',
            'video_url'         => $this->postString('video_url'),
            'video_orientation' => $this->postString('video_orientation') !== '' ? $this->postString('video_orientation') : TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => $this->postString('status') !== '' ? $this->postString('status') : TestimonialModel::STATUS_PUBLISHED,
        ];
    }

    /**
     * @param array<string, string>      $data
     * @param array<string, mixed>|null  $existing
     *
     * @return array<string, string>
     */
    private function validateTestimonial(array $data, ?UploadedFile $image, ?UploadedFile $video, ?array $existing, bool $removeImage = false, bool $removeVideo = false): array
    {
        $storage  = service('uploadStorage');
        $maxKb    = $storage->thumbnailMaxKb();
        $videoMax = $storage->testimonialVideoMaxKb();

        if ($image !== null && $image->getError() !== UPLOAD_ERR_OK) {
            return ['image' => UploadStorage::describeError($image, 'image', $maxKb)];
        }

        if ($video !== null && $video->getError() !== UPLOAD_ERR_OK) {
            return ['video_file' => UploadStorage::describeError($video, 'video', $videoMax)];
        }

        $rules = [
            'author_name'       => ['label' => 'Name', 'rules' => 'permit_empty|string|min_length[2]|max_length[120]|regex_match[/^[^\n]*$/]'],
            'author_role'       => ['label' => 'Role / title', 'rules' => 'permit_empty|string|max_length[150]|regex_match[/^[^\n]*$/]'],
            'course_name'       => ['label' => 'Course / program', 'rules' => 'permit_empty|string|max_length[180]|regex_match[/^[^\n]*$/]'],
            'rating'            => ['label' => 'Rating', 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[5]'],
            'quote'             => ['label' => 'Testimonial details', 'rules' => 'permit_empty|string|max_length[3000]'],
            'media_type'        => ['label' => 'Media type', 'rules' => 'required|in_list[image,video]'],
            'video_orientation' => ['label' => 'Video orientation', 'rules' => 'required|in_list[horizontal,vertical]'],
            'status'            => ['label' => 'Status', 'rules' => 'required|in_list[published,draft]'],
        ];

        if ($image !== null) {
            $maxDim         = $storage->thumbnailMaxDimension();
            $imageError     = 'The image must be a JPG, PNG, or WebP image.';
            $rules['image'] = [
                'label'  => 'Image',
                'rules'  => "is_image[image]|mime_in[image,image/jpeg,image/png,image/webp]|ext_in[image,jpg,jpeg,png,webp]|max_size[image,{$maxKb}]|max_dims[image,{$maxDim},{$maxDim}]",
                'errors' => [
                    'is_image' => $imageError,
                    'mime_in'  => $imageError,
                    'ext_in'   => $imageError,
                    'max_size' => 'The image must be ' . UploadStorage::formatKb($maxKb) . ' or smaller.',
                    'max_dims' => "The image must be at most {$maxDim}×{$maxDim} pixels.",
                ],
            ];
        }

        $errors = $this->validateData($data, $rules) ? [] : $this->validator->getErrors();

        if ($data['media_type'] === TestimonialModel::MEDIA_VIDEO && $this->usesUploadedVideo($data)) {
            $hasExistingVideo = $existing !== null && ! empty($existing['video_file']) && ! $removeVideo;

            if ($video === null && ! $hasExistingVideo) {
                $errors['video_file'] = 'Upload an MP4 or WebM video.';
            }
        } elseif ($data['media_type'] === TestimonialModel::MEDIA_VIDEO) {
            if ($data['video_url'] === '') {
                $errors['video_url'] = 'Enter a YouTube or Vimeo video URL.';
            } elseif (VideoEmbed::parse($data['video_url']) === null) {
                $errors['video_url'] = 'Enter a valid YouTube (including Shorts) or Vimeo link.';
            }
        } else {
            $hasExistingImage = $existing !== null && ! empty($existing['image']) && ! $removeImage;

            if ($image === null && ! $hasExistingImage) {
                $errors['image'] = 'Upload a testimonial image.';
            }
        }

        return $errors;
    }

    /**
     * @param array<string, string> $data
     *
     * @return array<string, mixed>
     */
    private function buildRow(array $data, ?string $newImage, ?string $oldImage, bool $removeImage, ?string $newVideo, ?string $oldVideo, bool $removeVideo): array
    {
        $isVideo  = $data['media_type'] === TestimonialModel::MEDIA_VIDEO;
        $uploaded = $isVideo && $this->usesUploadedVideo($data);
        $image    = $newImage ?? ($removeImage ? null : $oldImage);
        $video    = $uploaded ? ($newVideo ?? ($removeVideo ? null : $oldVideo)) : null;

        return [
            'author_name'       => $data['author_name'] !== '' ? $data['author_name'] : null,
            'author_role'       => $data['author_role'] !== '' ? $data['author_role'] : null,
            'course_name'       => $data['course_name'] !== '' ? $data['course_name'] : null,
            'rating'            => $data['rating'] !== '' ? (int) $data['rating'] : null,
            'quote'             => $data['quote'] !== '' ? $data['quote'] : null,
            'media_type'        => $data['media_type'],
            'image'             => $image !== '' ? $image : null,
            'video_url'         => $isVideo && ! $uploaded ? VideoEmbed::normalize($data['video_url']) : null,
            'video_file'        => $video !== '' ? $video : null,
            'video_orientation' => $isVideo ? $data['video_orientation'] : TestimonialModel::ORIENTATION_HORIZONTAL,
            'status'            => $data['status'],
        ];
    }

    /**
     * @param array<string, string> $data
     */
    private function usesUploadedVideo(array $data): bool
    {
        return $data['media_type'] === TestimonialModel::MEDIA_VIDEO && ($data['video_source'] ?? '') === 'upload';
    }

    private function postString(string $key): string
    {
        $value = $this->request->getPost($key);

        return is_string($value) ? trim($value) : '';
    }

    private function submittedFile(string $field): ?UploadedFile
    {
        $file = $this->request->getFile($field);

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $file;
    }
}
