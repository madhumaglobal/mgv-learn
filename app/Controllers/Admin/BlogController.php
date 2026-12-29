<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\UploadException;
use App\Libraries\ContentImages;
use App\Libraries\UploadStorage;
use App\Models\BlogPostModel;
use App\Models\CourseModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Uploads;
use Throwable;

/**
 * Admin → Blog: create and edit posts served at /blog/{slug}.
 */
class BlogController extends BaseController
{
    public function index(): string
    {
        return $this->render('admin/blog/index', [
            'pageTitle'    => 'Blog',
            'pageSubtitle' => 'Write posts, add a featured image, and publish them on the site.',
            'activeNav'    => 'blog',
            'posts'        => model(BlogPostModel::class)->adminListing(),
        ]);
    }

    public function new(): string
    {
        return $this->render('admin/blog/form', [
            'pageTitle'    => 'New post',
            'pageSubtitle' => 'Posts stay as drafts until you publish them.',
            'activeNav'    => 'blog',
            'post'         => null,
            'formAction'   => url_to('admin.blog.create'),
        ]);
    }

    public function create(): RedirectResponse
    {
        $formUrl = url_to('admin.blog.new');
        $data    = $this->postInput();
        $errors  = $this->validatePost($data, null);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $posts = model(BlogPostModel::class);

        if ($data['slug'] === '') {
            $data['slug'] = $posts->uniqueSlug($data['title']);
        }

        $data = $this->normalize($data, null);
        $stored = null;

        try {
            $stored = $this->applyImage($data, null);
            $id     = $posts->insert($data, true);
        } catch (UploadException $exception) {
            return $this->redirectWithInput($formUrl, ['featured_image' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            if ($stored !== null) {
                service('uploadStorage')->delete(UploadStorage::BLOG_IMAGES, $stored);
            }

            log_message('error', 'Creating blog post failed: {message}', ['message' => $exception->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The post could not be saved. Please try again.');
        }

        if ($id === false) {
            if ($stored !== null) {
                service('uploadStorage')->delete(UploadStorage::BLOG_IMAGES, $stored);
            }

            return $this->redirectWithInput($formUrl, $posts->errors(), 'The post could not be saved. Please try again.');
        }

        return redirect()->to(url_to('admin.blog.edit', (int) $id))->with('success', 'Post saved.');
    }

    public function edit(int $id): string
    {
        $post = $this->findPost($id);

        return $this->render('admin/blog/form', [
            'pageTitle'    => (string) $post['title'],
            'pageSubtitle' => 'Edit the post, its image, and how it appears in search.',
            'activeNav'    => 'blog',
            'post'         => $post,
            'formAction'   => url_to('admin.blog.update', $id),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $post    = $this->findPost($id);
        $formUrl = url_to('admin.blog.edit', $id);
        $data    = $this->postInput();
        $errors  = $this->validatePost($data, $id);

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $posts = model(BlogPostModel::class);

        if ($data['slug'] === '') {
            $data['slug'] = $posts->uniqueSlug($data['title'], $id);
        }

        $data   = $this->normalize($data, $post);
        $stored = null;

        try {
            $stored  = $this->applyImage($data, $post);
            $updated = $posts->update($id, $data);
        } catch (UploadException $exception) {
            return $this->redirectWithInput($formUrl, ['featured_image' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            if ($stored !== null) {
                service('uploadStorage')->delete(UploadStorage::BLOG_IMAGES, $stored);
            }

            log_message('error', 'Updating blog post {id} failed: {message}', ['id' => $id, 'message' => $exception->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The post could not be saved. Please try again.');
        }

        if ($updated === false) {
            if ($stored !== null) {
                service('uploadStorage')->delete(UploadStorage::BLOG_IMAGES, $stored);
            }

            return $this->redirectWithInput($formUrl, $posts->errors(), 'The post could not be saved. Please try again.');
        }

        $previous = isset($post['featured_image']) ? (string) $post['featured_image'] : '';

        if ($stored !== null && $previous !== '' && $previous !== $stored) {
            service('uploadStorage')->delete(UploadStorage::BLOG_IMAGES, $previous);
        }

        if ($stored === null && array_key_exists('featured_image', $data) && $data['featured_image'] === null && $previous !== '') {
            service('uploadStorage')->delete(UploadStorage::BLOG_IMAGES, $previous);
        }

        ContentImages::prune(service('uploadStorage'), $post['content'] ?? null, $data['content']);

        return redirect()->to($formUrl)->with('success', 'Post saved.');
    }

    public function delete(int $id): RedirectResponse
    {
        $post = $this->findPost($id);

        if (! model(BlogPostModel::class)->delete($id)) {
            return redirect()->to(url_to('admin.blog.edit', $id))->with('error', 'The post could not be deleted. Please try again.');
        }

        if (! empty($post['featured_image'])) {
            service('uploadStorage')->delete(UploadStorage::BLOG_IMAGES, (string) $post['featured_image']);
        }

        ContentImages::prune(service('uploadStorage'), $post['content'] ?? null);

        return redirect()->to(url_to('admin.blog'))
            ->with('success', sprintf('Post “%s” was deleted.', $post['title']));
    }

    /**
     * @return array<string, mixed>
     */
    private function findPost(int $id): array
    {
        $post = model(BlogPostModel::class)->find($id);

        if ($post === null) {
            throw PageNotFoundException::forPageNotFound('Post not found.');
        }

        return $post;
    }

    /**
     * @return array{title: string, slug: string, excerpt: string, content: string, meta_title: string, meta_description: string, status: string}
     */
    private function postInput(): array
    {
        $string = function (string $key): string {
            $value = $this->request->getPost($key);

            return is_string($value) ? trim($value) : '';
        };

        return [
            'title'            => $string('title'),
            'slug'             => strtolower($string('slug')),
            'excerpt'          => $string('excerpt'),
            'content'          => trim(str_replace(["\r\n", "\r"], "\n", (string) ($this->request->getPost('content') ?? ''))),
            'meta_title'       => $string('meta_title'),
            'meta_description' => $string('meta_description'),
            'status'           => $string('status'),
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, string>
     */
    private function validatePost(array $data, ?int $ignoreId): array
    {
        $singleLine = 'regex_match[/^[^\r\n]*$/]';
        $rules      = [
            'title'            => ['label' => 'Title', 'rules' => "required|string|min_length[2]|max_length[200]|{$singleLine}"],
            'slug'             => [
                'label'  => 'URL slug',
                'rules'  => 'permit_empty|min_length[2]|max_length[150]|regex_match[' . CourseModel::SLUG_PATTERN . ']',
                'errors' => ['regex_match' => 'Use lowercase letters, numbers, and single hyphens only.'],
            ],
            'excerpt'          => ['label' => 'Excerpt', 'rules' => "permit_empty|string|max_length[300]|{$singleLine}"],
            'content'          => ['label' => 'Content', 'rules' => 'permit_empty|string|max_length[20000]'],
            'meta_title'       => ['label' => 'Search title', 'rules' => "permit_empty|string|max_length[70]|{$singleLine}"],
            'meta_description' => ['label' => 'Search description', 'rules' => "permit_empty|string|max_length[160]|{$singleLine}"],
            'status'           => ['label' => 'Status', 'rules' => 'required|in_list[' . implode(',', BlogPostModel::STATUSES) . ']'],
        ];

        $errors = $this->validateData($data, $rules) ? [] : $this->validator->getErrors();
        $posts  = model(BlogPostModel::class);

        if (! isset($errors['slug']) && $data['slug'] !== '' && $posts->slugTaken($data['slug'], $ignoreId)) {
            $errors['slug'] = 'A post with this slug already exists.';
        }

        if (! isset($errors['content']) && $data['status'] === BlogPostModel::STATUS_PUBLISHED && $data['content'] === '') {
            $errors['content'] = 'Add some content before publishing.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed>      $data
     * @param array<string, mixed>|null $existing
     *
     * @return array<string, mixed>
     */
    private function normalize(array $data, ?array $existing): array
    {
        foreach (['excerpt', 'meta_title', 'meta_description'] as $field) {
            $data[$field] = $data[$field] === '' ? null : $data[$field];
        }

        $data['content'] = $data['content'] === '' ? null : $data['content'];

        $alreadyPublished = $existing !== null && ! empty($existing['published_at']);

        if ($data['status'] === BlogPostModel::STATUS_PUBLISHED && ! $alreadyPublished) {
            $data['published_at'] = date('Y-m-d H:i:s');
        }

        return $data;
    }

    /**
     * Stores a replacement image, or clears the current one.
     *
     * @param array<string, mixed>      $data
     * @param array<string, mixed>|null $existing
     *
     * @return string|null The newly stored filename, when one was uploaded
     *
     * @throws UploadException
     */
    private function applyImage(array &$data, ?array $existing): ?string
    {
        $file = $this->request->getFile('featured_image');

        if ($file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if ($file->getError() !== UPLOAD_ERR_OK) {
                $limit = UploadStorage::effectiveMaxKb(config(Uploads::class)->blogImageMaxKb);

                throw new UploadException(UploadStorage::describeError($file, 'featured image', $limit));
            }

            $stored                 = service('uploadStorage')->storeBlogImage($file);
            $data['featured_image'] = $stored;

            return $stored;
        }

        if ($this->request->getPost('remove_featured_image') === '1' && ! empty($existing['featured_image'])) {
            $data['featured_image'] = null;
        }

        return null;
    }
}
