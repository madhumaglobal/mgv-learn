<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Admin-managed public pages served at /p/{slug}.
 */
class PageModel extends Model
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED];

    /**
     * Slugs that would be confusing next to built-in pages.
     */
    public const RESERVED_SLUGS = ['about', 'contact', 'courses', 'testimonials', 'blog', 'login', 'register', 'admin', 'student'];

    protected $table            = 'pages';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'title',
        'slug',
        'content',
        'meta_description',
        'status',
        'show_in_footer',
        'show_testimonials',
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
        return $this->orderBy('title', 'ASC')->findAll();
    }

    /**
     * Published pages the admin chose to list in the footer.
     *
     * @return list<array<string, mixed>>
     */
    public function footerPages(): array
    {
        return $this->select('title, slug')
            ->where('status', self::STATUS_PUBLISHED)
            ->where('show_in_footer', 1)
            ->orderBy('title', 'ASC')
            ->findAll();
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
     * Builds a slug from a title that is unique across pages.
     */
    public function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        helper(['url', 'text']);

        $base = substr(url_title(convert_accented_characters($title), '-', true), 0, 150);
        $base = trim($base, '-') !== '' ? trim($base, '-') : 'page';

        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-page';
        }

        $slug = $base;

        for ($suffix = 2; $this->slugTaken($slug, $ignoreId); $suffix++) {
            $slug = $base . '-' . $suffix;
        }

        return $slug;
    }
}
