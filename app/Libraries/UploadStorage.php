<?php

namespace App\Libraries;

use App\Exceptions\UploadException;
use CodeIgniter\Files\File;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Uploads;
use GdImage;
use InvalidArgumentException;

/**
 * Private storage for course thumbnails and lesson PDFs.
 *
 * - Files live under `writable/uploads/<category>/`, outside the web root.
 * - Stored names are random (32 hex chars + a fixed extension chosen from the
 *   detected content type); client-supplied names are never used on disk.
 * - Images are decoded and re-encoded with GD, which discards metadata and any
 *   appended payloads. PDFs must carry a real PDF signature.
 * - Lookups only accept names matching the generated pattern and are resolved
 *   with realpath() inside the category directory, so path traversal is rejected.
 */
class UploadStorage
{
    public const THUMBNAILS         = 'course-thumbnails';
    public const LESSON_FILES       = 'lesson-files';
    public const SITE_BRANDING      = 'site-branding';
    public const TESTIMONIAL_VIDEOS = 'testimonial-videos';
    public const AVATARS            = 'avatars';
    public const BLOG_IMAGES        = 'blog-images';
    public const CONTENT_IMAGES     = 'content-images';

    private const NAME_PATTERNS = [
        self::THUMBNAILS         => '/^[a-f0-9]{32}\.(?:jpg|png|webp)$/',
        self::LESSON_FILES       => '/^[a-f0-9]{32}\.pdf$/',
        self::SITE_BRANDING      => '/^[a-f0-9]{32}\.(?:jpg|png|webp)$/',
        self::TESTIMONIAL_VIDEOS => '/^[a-f0-9]{32}\.(?:mp4|webm)$/',
        self::AVATARS            => '/^[a-f0-9]{32}\.(?:jpg|png|webp)$/',
        self::BLOG_IMAGES        => '/^[a-f0-9]{32}\.(?:jpg|png|webp)$/',
        self::CONTENT_IMAGES     => '/^[a-f0-9]{32}\.(?:jpg|png|webp)$/',
    ];

    public function __construct(private readonly Uploads $config)
    {
    }

    public function thumbnailMaxKb(): int
    {
        return self::effectiveMaxKb($this->config->thumbnailMaxKb);
    }

    public function pdfMaxKb(): int
    {
        return self::effectiveMaxKb($this->config->pdfMaxKb);
    }

    public function thumbnailMaxDimension(): int
    {
        return $this->config->thumbnailMaxDimension;
    }

    public function logoMaxKb(): int
    {
        return self::effectiveMaxKb($this->config->logoMaxKb);
    }

    public function faviconMaxKb(): int
    {
        return self::effectiveMaxKb($this->config->faviconMaxKb);
    }

    public function testimonialVideoMaxKb(): int
    {
        return self::effectiveMaxKb($this->config->testimonialVideoMaxKb);
    }

    /**
     * Validates, re-encodes, and stores a course thumbnail.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeThumbnail(UploadedFile $file): string
    {
        return $this->storeImage(
            $file,
            self::THUMBNAILS,
            'thumbnail',
            $this->config->thumbnailMaxDimension,
            $this->config->thumbnailOutputWidth
        );
    }

    /**
     * Validates, re-encodes, and stores a website logo.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeLogo(UploadedFile $file): string
    {
        return $this->storeImage($file, self::SITE_BRANDING, 'logo', 2000, 600);
    }

    /**
     * Validates, resizes to 64x64 PNG, and stores a website favicon.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeFavicon(UploadedFile $file): string
    {
        return $this->storeImage($file, self::SITE_BRANDING, 'favicon', 1024, 64, 64, true);
    }

    /**
     * Validates, re-encodes, and stores a general site/page image (e.g. About story image).
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeSiteImage(UploadedFile $file): string
    {
        return $this->storeImage(
            $file,
            self::SITE_BRANDING,
            'image',
            $this->config->thumbnailMaxDimension,
            $this->config->thumbnailOutputWidth
        );
    }

    /**
     * Validates, center-crops to a square, and stores a profile photo.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeAvatar(UploadedFile $file): string
    {
        $maxKb = self::effectiveMaxKb($this->config->avatarMaxKb);
        $size  = $file->getSize();

        if ($size !== false && $size > $maxKb * 1024) {
            throw new UploadException('The profile photo must be ' . self::formatKb($maxKb) . ' or smaller.');
        }

        return $this->storeImage($file, self::AVATARS, 'profile photo', 3000, 256, 256, false, true);
    }

    /**
     * Validates, re-encodes, and stores a blog featured image.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeBlogImage(UploadedFile $file): string
    {
        $maxKb = self::effectiveMaxKb($this->config->blogImageMaxKb);
        $size  = $file->getSize();

        if ($size !== false && $size > $maxKb * 1024) {
            throw new UploadException('The featured image must be ' . self::formatKb($maxKb) . ' or smaller.');
        }

        return $this->storeImage(
            $file,
            self::BLOG_IMAGES,
            'featured image',
            $this->config->thumbnailMaxDimension,
            $this->config->blogImageOutputWidth
        );
    }

    public function contentImageMaxKb(): int
    {
        return self::effectiveMaxKb($this->config->contentImageMaxKb);
    }

    /**
     * Validates, re-encodes, and stores an image placed inside editor content.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeContentImage(UploadedFile $file): string
    {
        $maxKb = $this->contentImageMaxKb();
        $size  = $file->getSize();

        if ($size !== false && $size > $maxKb * 1024) {
            throw new UploadException('The image must be ' . self::formatKb($maxKb) . ' or smaller.');
        }

        return $this->storeImage(
            $file,
            self::CONTENT_IMAGES,
            'image',
            $this->config->thumbnailMaxDimension,
            $this->config->contentImageOutputWidth
        );
    }

    /**
     * @throws UploadException
     */
    private function storeImage(
        UploadedFile $file,
        string $category,
        string $label,
        int $maxDimension,
        int $outputWidth,
        ?int $fixedHeight = null,
        bool $forcePng = false,
        bool $squareCrop = false,
    ): string {
        $source = $this->assertUploaded($file);
        $info   = @getimagesize($source);

        if ($info === false) {
            throw new UploadException("The {$label} is not a valid image.");
        }

        [$width, $height, $type] = $info;

        if ($width < 1 || $height < 1 || $width > $maxDimension || $height > $maxDimension) {
            throw new UploadException("The {$label} must be at most {$maxDimension}×{$maxDimension} pixels.");
        }

        [$image, $extension] = match ($type) {
            IMAGETYPE_JPEG => [@imagecreatefromjpeg($source), 'jpg'],
            IMAGETYPE_PNG  => [@imagecreatefrompng($source), 'png'],
            IMAGETYPE_WEBP => [function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false, 'webp'],
            default        => [false, ''],
        };

        if (! $image instanceof GdImage) {
            throw new UploadException("The {$label} must be a JPG, PNG, or WebP image.");
        }

        if ($forcePng) {
            $extension = 'png';
        }

        $srcX = 0;
        $srcY = 0;
        $srcW = $width;
        $srcH = $height;

        if ($squareCrop) {
            $side         = min($width, $height);
            $srcX         = (int) (($width - $side) / 2);
            $srcY         = (int) (($height - $side) / 2);
            $srcW         = $side;
            $srcH         = $side;
            $targetWidth  = $outputWidth;
            $targetHeight = $fixedHeight ?? $outputWidth;
        } else {
            $targetWidth  = $fixedHeight !== null ? $outputWidth : min($width, $outputWidth);
            $targetHeight = $fixedHeight ?? max(1, (int) round($height * $targetWidth / $width));
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($extension !== 'jpg') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        }

        imagecopyresampled($canvas, $image, 0, 0, $srcX, $srcY, $targetWidth, $targetHeight, $srcW, $srcH);

        $filename = $this->generateName($extension);
        $target   = $this->directory($category) . $filename;

        $saved = match ($extension) {
            'jpg'  => imagejpeg($canvas, $target, 85),
            'png'  => imagepng($canvas, $target, 6),
            'webp' => function_exists('imagewebp') && imagewebp($canvas, $target, 85),
        };

        unset($image, $canvas);

        if (! $saved) {
            @unlink($target);

            throw new UploadException("The {$label} could not be processed. Please try another image.");
        }

        @chmod($target, 0644);

        return $filename;
    }

    /**
     * Validates and stores a PDF lesson file.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storePdf(UploadedFile $file): string
    {
        $source = $this->assertUploaded($file);

        if (! self::isPdf($source)) {
            throw new UploadException('The lesson file must be a valid PDF document.');
        }

        $filename = $this->generateName('pdf');
        $target   = $this->directory(self::LESSON_FILES) . $filename;
        $stored   = is_uploaded_file($source) ? move_uploaded_file($source, $target) : copy($source, $target);

        if (! $stored) {
            throw new UploadException('The PDF could not be saved. Please try again.');
        }

        @chmod($target, 0644);

        return $filename;
    }

    /**
     * Validates and stores an uploaded testimonial video (MP4 or WebM).
     *
     * The file is moved as-is after its container signature is checked. It is
     * not transcoded.
     *
     * @return string The stored filename
     *
     * @throws UploadException
     */
    public function storeTestimonialVideo(UploadedFile $file): string
    {
        $source    = $this->assertUploaded($file);
        $extension = strtolower((string) $file->getClientExtension());
        $maxKb     = $this->testimonialVideoMaxKb();

        if (! in_array($extension, ['mp4', 'webm'], true) || ! self::isVideo($source, $extension)) {
            throw new UploadException('The video must be an MP4 or WebM file.');
        }

        $size = filesize($source);

        if ($size !== false && $size > $maxKb * 1024) {
            throw new UploadException('The video must be ' . self::formatKb($maxKb) . ' or smaller.');
        }

        $filename = $this->generateName($extension);
        $target   = $this->directory(self::TESTIMONIAL_VIDEOS) . $filename;
        $stored   = is_uploaded_file($source) ? move_uploaded_file($source, $target) : copy($source, $target);

        if (! $stored) {
            throw new UploadException('The video could not be saved. Please try again.');
        }

        @chmod($target, 0644);

        return $filename;
    }

    /**
     * Stores generated PDF contents (used by development seeders).
     */
    public function storePdfContents(string $contents): string
    {
        if (! str_starts_with($contents, '%PDF-')) {
            throw new UploadException('Generated contents are not a PDF document.');
        }

        $filename = $this->generateName('pdf');
        $target   = $this->directory(self::LESSON_FILES) . $filename;

        if (file_put_contents($target, $contents) === false) {
            throw new UploadException('The PDF could not be saved.');
        }

        @chmod($target, 0644);

        return $filename;
    }

    /**
     * Resolves a stored filename to an absolute path, or null if the name is
     * not a valid generated name or the file does not exist.
     */
    public function path(string $category, ?string $filename): ?string
    {
        if ($filename === null || ! isset(self::NAME_PATTERNS[$category])
            || preg_match(self::NAME_PATTERNS[$category], $filename) !== 1) {
            return null;
        }

        $directory = realpath($this->directory($category));

        if ($directory === false) {
            return null;
        }

        $path = realpath($directory . DIRECTORY_SEPARATOR . $filename);

        if ($path === false || ! str_starts_with($path, $directory . DIRECTORY_SEPARATOR) || ! is_file($path)) {
            return null;
        }

        return $path;
    }

    public function delete(string $category, ?string $filename): void
    {
        $path = $this->path($category, $filename);

        if ($path !== null) {
            @unlink($path);
        }
    }

    /**
     * Describes a failed upload in user-facing terms.
     */
    public static function describeError(UploadedFile $file, string $label, int $maxKb): string
    {
        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => sprintf('The %s is larger than the %s upload limit.', $label, self::formatKb($maxKb)),
            UPLOAD_ERR_PARTIAL                        => sprintf('The %s was only partially uploaded. Please try again.', $label),
            default                                   => sprintf('The %s could not be uploaded. Please try again.', $label),
        };
    }

    /**
     * The configured limit, capped by PHP's upload_max_filesize and post_max_size.
     */
    public static function effectiveMaxKb(int $configuredKb): int
    {
        $limits = [$configuredKb];

        foreach (['upload_max_filesize', 'post_max_size'] as $directive) {
            $bytes = self::iniBytes((string) ini_get($directive));

            if ($bytes > 0) {
                $limits[] = intdiv($bytes, 1024);
            }
        }

        return max(1, min($limits));
    }

    public static function formatKb(int $kb): string
    {
        return $kb >= 1024
            ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.') . ' MB'
            : $kb . ' KB';
    }

    private static function isPdf(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $signature = (string) fread($handle, 5);
        fclose($handle);

        return $signature === '%PDF-' && (new File($path))->getMimeType() === 'application/pdf';
    }

    /**
     * Confirms a real MP4 (ftyp box) or WebM (EBML header). The client
     * extension must already match.
     */
    private static function isVideo(string $path, string $extension): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $header = (string) fread($handle, 64);
        fclose($handle);

        if ($extension === 'webm') {
            return str_starts_with($header, "\x1A\x45\xDF\xA3");
        }

        return str_contains(substr($header, 4, 8), 'ftyp');
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return 0;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g'     => $number * 1024 ** 3,
            'm'     => $number * 1024 ** 2,
            'k'     => $number * 1024,
            default => $number,
        };
    }

    /**
     * @throws UploadException
     */
    private function assertUploaded(UploadedFile $file): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new UploadException('The file could not be uploaded. Please try again.');
        }

        $source = $file->getTempName();

        // The test runner injects files directly instead of through an HTTP upload.
        if (! is_uploaded_file($source) && ENVIRONMENT !== 'testing') {
            throw new UploadException('The file could not be uploaded. Please try again.');
        }

        return $source;
    }

    private function generateName(string $extension): string
    {
        return bin2hex(random_bytes(16)) . '.' . $extension;
    }

    private function directory(string $category): string
    {
        if (! isset(self::NAME_PATTERNS[$category])) {
            throw new InvalidArgumentException('Unknown upload category.');
        }

        $directory = rtrim($this->config->storagePath, '/\\') . DIRECTORY_SEPARATOR . $category . DIRECTORY_SEPARATOR;

        if (! is_dir($directory)) {
            if (! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
                throw new UploadException('The upload directory is not writable.');
            }

            @file_put_contents($directory . 'index.html', '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><p>Directory access is forbidden.</p></body></html>');
        }

        return $directory;
    }
}
