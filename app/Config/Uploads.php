<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Upload storage and limits for course media.
 *
 * Files are stored under `writable/` (outside the public web root) and are only
 * ever served through MGV Learn controllers. Override any value from `.env`,
 * e.g. `uploads.pdfMaxKb = 51200`.
 */
class Uploads extends BaseConfig
{
    /**
     * Private storage root. Must never point inside `public/`.
     */
    public string $storagePath = WRITEPATH . 'uploads/';

    /**
     * Maximum course thumbnail upload size in kilobytes.
     */
    public int $thumbnailMaxKb = 2048;

    /**
     * Largest accepted source image width/height in pixels. Keeps image
     * processing within typical shared-hosting memory limits.
     */
    public int $thumbnailMaxDimension = 3000;

    /**
     * Thumbnails wider than this are scaled down when re-encoded.
     */
    public int $thumbnailOutputWidth = 1280;

    /**
     * Maximum PDF lesson material size in kilobytes.
     */
    public int $pdfMaxKb = 20480;

    /**
     * Maximum site logo upload size in kilobytes.
     */
    public int $logoMaxKb = 1024;

    /**
     * Maximum favicon upload size in kilobytes.
     */
    public int $faviconMaxKb = 512;

    /**
     * Maximum profile photo upload size in kilobytes.
     */
    public int $avatarMaxKb = 2048;

    /**
     * Maximum blog featured image upload size in kilobytes.
     */
    public int $blogImageMaxKb = 3072;

    /**
     * Featured images wider than this are scaled down when re-encoded.
     */
    public int $blogImageOutputWidth = 1200;

    /**
     * Maximum upload size in kilobytes for an image placed inside editor content.
     */
    public int $contentImageMaxKb = 3072;

    /**
     * Editor content images wider than this are scaled down when re-encoded.
     */
    public int $contentImageOutputWidth = 1200;

    /**
     * Maximum uploaded testimonial video size in kilobytes.
     * Also capped by PHP's upload_max_filesize and post_max_size.
     */
    public int $testimonialVideoMaxKb = 51200;
}
