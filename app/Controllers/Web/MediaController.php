<?php

namespace App\Controllers\Web;

use App\Controllers\BaseController;
use App\Libraries\ContentImages;
use App\Libraries\UploadStorage;
use App\Models\BlogPostModel;
use App\Models\CourseModel;
use App\Models\TestimonialModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Serves uploaded media from private storage after access checks.
 */
class MediaController extends BaseController
{
    private const IMAGE_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    /**
     * Thumbnails of published courses are public; others are visible to admins only.
     */
    public function courseThumbnail(string $filename): DownloadResponse
    {
        $filename = self::storedName($filename);
        $path = service('uploadStorage')->path(UploadStorage::THUMBNAILS, $filename);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $course = model(CourseModel::class)->select('id, status')->where('thumbnail', $filename)->first();

        if ($course === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $public = $course['status'] === CourseModel::STATUS_PUBLISHED;

        if (! $public && ! $this->auth->hasRole(UserModel::ROLE_ADMIN)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $this->inlineFile(
            $path,
            'course-' . $course['id'] . '.' . $extension,
            self::IMAGE_TYPES[$extension],
            $public ? 'public, max-age=86400' : 'private, no-store'
        );
    }

    /**
     * Serves active site assets (logo, favicon, About story image, and
     * testimonial images) from private storage.
     */
    public function siteAsset(string $filename): DownloadResponse
    {
        $filename = self::storedName($filename);
        $path = service('uploadStorage')->path(UploadStorage::SITE_BRANDING, $filename);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $activeFiles = array_filter([
            $this->settings->siteLogo(),
            $this->settings->siteFavicon(),
            $this->settings->aboutStoryImage(),
        ]);

        $cacheControl = 'public, max-age=86400';
        $name         = 'asset';

        if (in_array($filename, $activeFiles, true)) {
            $name = match ($filename) {
                $this->settings->siteFavicon()     => 'favicon',
                $this->settings->aboutStoryImage() => 'about-story',
                default                            => 'logo',
            };
        } else {
            $testimonial = model(TestimonialModel::class)
                ->select('id, status')
                ->where('image', $filename)
                ->first();

            if ($testimonial === null) {
                throw PageNotFoundException::forPageNotFound();
            }

            $public = $testimonial['status'] === TestimonialModel::STATUS_PUBLISHED;

            if (! $public && ! $this->auth->hasRole(UserModel::ROLE_ADMIN)) {
                throw PageNotFoundException::forPageNotFound();
            }

            $name         = 'testimonial-' . $testimonial['id'];
            $cacheControl = $public ? 'public, max-age=86400' : 'private, no-store';
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $this->inlineFile(
            $path,
            $name . '.' . $extension,
            self::IMAGE_TYPES[$extension],
            $cacheControl
        );
    }

    /**
     * Streams an uploaded testimonial video. Published videos are public;
     * drafts are visible to admins only. Supports byte ranges so the player
     * can seek.
     */
    public function testimonialVideo(string $filename): ResponseInterface
    {
        $filename = self::storedName($filename);
        $path = service('uploadStorage')->path(UploadStorage::TESTIMONIAL_VIDEOS, $filename);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $testimonial = model(TestimonialModel::class)
            ->select('id, status')
            ->where('video_file', $filename)
            ->first();

        if ($testimonial === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $public = $testimonial['status'] === TestimonialModel::STATUS_PUBLISHED;

        if (! $public && ! $this->auth->hasRole(UserModel::ROLE_ADMIN)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime      = $extension === 'webm' ? 'video/webm' : 'video/mp4';
        $size      = filesize($path);

        if ($size === false) {
            throw PageNotFoundException::forPageNotFound();
        }

        $start  = 0;
        $end    = $size - 1;
        $status = 200;
        $range  = $this->request->getHeaderLine('Range');

        if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $matches) === 1) {
            $start = $matches[1] === '' ? 0 : (int) $matches[1];
            $end   = $matches[2] === '' ? $size - 1 : (int) $matches[2];

            if ($start > $end || $start >= $size) {
                return $this->response
                    ->setStatusCode(416)
                    ->setHeader('Content-Range', 'bytes */' . $size);
            }

            $end    = min($end, $size - 1);
            $status = 206;
        }

        $length = $end - $start + 1;
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($start > 0) {
            fseek($handle, $start);
        }

        $body = (string) fread($handle, $length);
        fclose($handle);

        $response = $this->response
            ->setStatusCode($status)
            ->setContentType($mime)
            ->setHeader('Accept-Ranges', 'bytes')
            ->setHeader('Content-Length', (string) $length)
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Content-Disposition', 'inline; filename="testimonial-' . (int) $testimonial['id'] . '.' . $extension . '"')
            ->setHeader('Cache-Control', $public ? 'public, max-age=86400' : 'private, no-store')
            ->setBody($body);

        if ($status === 206) {
            $response->setHeader('Content-Range', "bytes {$start}-{$end}/{$size}");
        }

        return $response;
    }

    /**
     * Serves a profile photo to its owner, or to an admin.
     */
    public function avatar(string $filename): DownloadResponse
    {
        $filename = self::storedName($filename);
        $path = service('uploadStorage')->path(UploadStorage::AVATARS, $filename);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $owner = model(UserModel::class)
            ->select('id, status')
            ->where('avatar', $filename)
            ->first();
        $viewer = $this->auth->user();

        if (
            $owner === null
            || $owner['status'] !== UserModel::STATUS_ACTIVE
            || $viewer === null
            || ((int) $viewer['id'] !== (int) $owner['id'] && ! $this->auth->hasRole(UserModel::ROLE_ADMIN))
        ) {
            throw PageNotFoundException::forPageNotFound();
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $this->inlineFile(
            $path,
            'profile.' . $extension,
            self::IMAGE_TYPES[$extension],
            'private, no-store'
        );
    }

    /**
     * Featured images of published posts are public. Draft images are visible
     * to admins only, so the editor can preview them.
     */
    public function blogImage(string $filename): DownloadResponse
    {
        $filename = self::storedName($filename);
        $path = service('uploadStorage')->path(UploadStorage::BLOG_IMAGES, $filename);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $post = model(BlogPostModel::class)
            ->select('id, status')
            ->where('featured_image', $filename)
            ->first();

        if ($post === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $public = $post['status'] === BlogPostModel::STATUS_PUBLISHED;

        if (! $public && ! $this->auth->hasRole(UserModel::ROLE_ADMIN)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $this->inlineFile(
            $path,
            'post-' . $post['id'] . '.' . $extension,
            self::IMAGE_TYPES[$extension],
            $public ? 'public, max-age=86400' : 'private, no-store'
        );
    }

    /**
     * Images inside published content are public. Images in drafts, or not yet
     * saved with any content, are visible to admins only.
     */
    public function contentImage(string $filename): DownloadResponse
    {
        $filename = self::storedName($filename);
        $path = service('uploadStorage')->path(UploadStorage::CONTENT_IMAGES, $filename);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $public = ContentImages::isReferenced($filename, true);

        if (! $public && ! $this->auth->hasRole(UserModel::ROLE_ADMIN)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $this->inlineFile(
            $path,
            'content-' . $filename,
            self::IMAGE_TYPES[$extension],
            $public ? 'public, max-age=86400' : 'private, no-store'
        );
    }

    /**
     * Accepts both the hyphenated form from media_url() and the original filename.
     */
    private static function storedName(string $segment): string
    {
        return (string) preg_replace('/^([a-f0-9]{32})-([a-z0-9]+)$/', '$1.$2', $segment);
    }
}
