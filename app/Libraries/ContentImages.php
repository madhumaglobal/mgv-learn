<?php

namespace App\Libraries;

use App\Models\BlogPostModel;
use App\Models\CourseModel;
use App\Models\PageModel;

/**
 * Images embedded in formatted content as `![description](/media/content/<file>)`.
 */
class ContentImages
{
    public const PREFIX = '/media/content/';

    /**
     * Matches one whole line holding an uploaded content image.
     */
    public const LINE_PATTERN = '/^!\[([^\]\r\n]{0,200})\]\(\/media\/content\/([a-f0-9]{32}\.(?:jpg|png|webp))\)$/u';

    /**
     * @return list<string> Stored filenames referenced by the content
     */
    public static function filenames(?string $content): array
    {
        preg_match_all('#/media/content/([a-f0-9]{32}\.(?:jpg|png|webp))#', (string) $content, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Whether any blog post, course, or page references the image.
     */
    public static function isReferenced(string $filename, bool $publishedOnly = false): bool
    {
        $reference = self::PREFIX . $filename;
        $sources   = [
            [BlogPostModel::class, 'content', BlogPostModel::STATUS_PUBLISHED],
            [CourseModel::class, 'description', CourseModel::STATUS_PUBLISHED],
            [PageModel::class, 'content', PageModel::STATUS_PUBLISHED],
        ];

        foreach ($sources as [$modelClass, $column, $published]) {
            $query = model($modelClass)->like($column, $reference);

            if ($publishedOnly) {
                $query->where('status', $published);
            }

            if ($query->countAllResults() > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deletes images that were in `$before` and are no longer referenced anywhere.
     * Call after the new content has been saved or the old record deleted.
     */
    public static function prune(UploadStorage $storage, ?string $before, ?string $after = null): void
    {
        foreach (array_diff(self::filenames($before), self::filenames($after)) as $filename) {
            if (! self::isReferenced($filename)) {
                $storage->delete(UploadStorage::CONTENT_IMAGES, $filename);
            }
        }
    }
}
