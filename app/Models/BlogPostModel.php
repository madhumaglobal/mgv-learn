<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Blog posts served at /blog/{slug}.
 */
class BlogPostModel extends Model
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED];

    protected $table            = 'blog_posts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'title',
        'slug',
        'excerpt',
        'content',
        'featured_image',
        'meta_title',
        'meta_description',
        'status',
        'published_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function findPublishedBySlug(string $slug): ?array
    {
        if (preg_match(CourseModel::SLUG_PATTERN, $slug) !== 1) {
            return null;
        }

        return $this->where('slug', $slug)->where('status', self::STATUS_PUBLISHED)->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function adminListing(): array
    {
        return $this->orderBy('updated_at', 'DESC')->orderBy('id', 'DESC')->findAll();
    }

    /**
     * Published posts, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function publishedPage(int $perPage = 9): array
    {
        return $this->where('status', self::STATUS_PUBLISHED)
            ->orderBy('published_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->paginate($perPage);
    }

    public function slugTaken(string $slug, ?int $ignoreId = null): bool
    {
        $builder = $this->db->table($this->table)->where('slug', $slug);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * Builds a slug from a title that is unique across posts.
     */
    public function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        helper(['url', 'text']);

        $base = substr(url_title(convert_accented_characters($title), '-', true), 0, 140);
        $base = trim($base, '-') !== '' ? trim($base, '-') : 'post';
        $slug = $base;

        for ($suffix = 2; $this->slugTaken($slug, $ignoreId); $suffix++) {
            $slug = $base . '-' . $suffix;
        }

        return $slug;
    }
}
