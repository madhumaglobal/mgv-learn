<?php

namespace App\Models;

use CodeIgniter\Model;

class CourseModel extends Model
{
    public const ACCESS_FREE     = 'free';
    public const ACCESS_PAID     = 'paid';
    public const ACCESS_EXTERNAL = 'external';

    public const ACCESS_TYPES = [self::ACCESS_FREE, self::ACCESS_PAID, self::ACCESS_EXTERNAL];

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED  = 'archived';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED];

    /**
     * Lowercase words separated by single hyphens.
     */
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    protected $table            = 'courses';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'title',
        'slug',
        'short_description',
        'description',
        'thumbnail',
        'price',
        'sale_price',
        'access_type',
        'external_url',
        'external_button_text',
        'external_new_tab',
        'status',
        'is_featured',
        'show_testimonials',
        'sort_order',
        'published_at',
        'created_by',
    ];

    public const CATALOG_SORTS = ['order', 'newest', 'title', 'price_low', 'price_high'];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'id'                   => 'permit_empty|is_natural_no_zero',
        'title'                => 'required|string|min_length[3]|max_length[200]',
        'slug'                 => 'required|regex_match[/^[a-z0-9]+(?:-[a-z0-9]+)*$/]|min_length[2]|max_length[220]|is_unique[courses.slug,id,{id}]',
        'short_description'    => 'permit_empty|string|max_length[500]',
        'description'          => 'permit_empty|string',
        'thumbnail'            => 'permit_empty|string|max_length[255]',
        'price'                => 'required|decimal|greater_than_equal_to[0]',
        'sale_price'           => 'permit_empty|decimal|greater_than_equal_to[0]',
        'access_type'          => 'required|in_list[free,paid,external]',
        'external_url'         => 'permit_empty|string|max_length[500]',
        'external_button_text' => 'permit_empty|string|max_length[80]',
        'external_new_tab'     => 'permit_empty|in_list[0,1]',
        'status'               => 'required|in_list[draft,published,archived]',
        'is_featured'          => 'permit_empty|in_list[0,1]',
        'show_testimonials'    => 'permit_empty|in_list[0,1]',
        'sort_order'           => 'permit_empty|is_natural',
        'published_at'         => 'permit_empty|valid_date[Y-m-d H:i:s]',
        'created_by'           => 'required|is_natural_no_zero',
    ];

    protected $validationMessages = [
        'slug' => [
            'is_unique' => 'A course with this URL slug already exists.',
        ],
    ];

    public function findBySlug(string $slug): ?array
    {
        return $this->where('slug', $slug)->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findPublished(): array
    {
        return $this->where('status', self::STATUS_PUBLISHED)
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    public function findPublishedBySlug(string $slug): ?array
    {
        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            return null;
        }

        return $this->where('slug', $slug)->where('status', self::STATUS_PUBLISHED)->first();
    }

    /**
     * Prepares the public catalog query: published courses only, with counts and
     * total duration of their published lessons. Call paginate() or findAll().
     *
     * @param string|null $search Matches title or short description
     * @param string|null $access 'free' or 'paid'; anything else lists both
     * @param string|null $sort   One of self::CATALOG_SORTS; defaults to newest
     */
    public function catalog(?string $search = null, ?string $access = null, ?string $sort = null): static
    {
        $courses   = $this->db->prefixTable('courses');
        $lessons   = $this->db->prefixTable('lessons');
        $published = $this->db->escape(LessonModel::STATUS_PUBLISHED);
        $lessonsOf = "FROM {$lessons} WHERE {$lessons}.course_id = {$courses}.id AND {$lessons}.status = {$published}";

        $this->select('courses.id, courses.title, courses.slug, courses.short_description, courses.thumbnail, courses.price, courses.sale_price, courses.access_type, courses.external_url, courses.external_button_text, courses.external_new_tab, courses.is_featured, courses.published_at')
            ->select("(SELECT COUNT(*) {$lessonsOf}) AS lesson_count", false)
            ->select("(SELECT COALESCE(SUM({$lessons}.duration), 0) {$lessonsOf}) AS total_duration", false)
            ->where('courses.status', self::STATUS_PUBLISHED);

        $search = trim((string) $search);

        if ($search !== '') {
            $this->groupStart()
                ->like('courses.title', $search)
                ->orLike('courses.short_description', $search)
                ->groupEnd();
        }

        if ($access === self::ACCESS_FREE) {
            $this->groupStart()
                ->where('courses.access_type', self::ACCESS_FREE)
                ->orGroupStart()
                ->where('courses.access_type', self::ACCESS_EXTERNAL)
                ->where('courses.price <=', 0)
                ->groupEnd()
                ->groupEnd();
        } elseif ($access === self::ACCESS_PAID) {
            $this->groupStart()
                ->where('courses.access_type', self::ACCESS_PAID)
                ->orGroupStart()
                ->where('courses.access_type', self::ACCESS_EXTERNAL)
                ->where('courses.price >', 0)
                ->groupEnd()
                ->groupEnd();
        }

        $effectivePrice = "CASE WHEN {$courses}.access_type = " . $this->db->escape(self::ACCESS_FREE)
            . " THEN 0 WHEN {$courses}.sale_price IS NOT NULL THEN {$courses}.sale_price ELSE {$courses}.price END";

        match ($sort) {
            'newest'     => $this->orderBy('courses.published_at', 'DESC')->orderBy('courses.id', 'DESC'),
            'title'      => $this->orderBy('courses.title', 'ASC')->orderBy('courses.id', 'ASC'),
            'price_low'  => $this->orderBy($effectivePrice, 'ASC', false)->orderBy('courses.id', 'ASC'),
            'price_high' => $this->orderBy($effectivePrice, 'DESC', false)->orderBy('courses.id', 'DESC'),
            default      => $this->orderBy('courses.sort_order', 'ASC')->orderBy('courses.id', 'ASC'),
        };

        return $this;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function featured(int $limit = 6): array
    {
        return $this->catalog()->where('courses.is_featured', 1)->findAll($limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentlyPublished(int $limit = 6, array $excludeIds = []): array
    {
        $this->catalog(null, null, 'newest');

        if ($excludeIds !== []) {
            $this->whereNotIn('courses.id', $excludeIds);
        }

        return $this->findAll($limit);
    }

    /**
     * @return array{courses: int, lessons: int}
     */
    public function publicStats(): array
    {
        $courses = $this->where('status', self::STATUS_PUBLISHED)->countAllResults();
        $lessons = $this->db->table('lessons')
            ->join('courses', 'courses.id = lessons.course_id')
            ->where('courses.status', self::STATUS_PUBLISHED)
            ->where('lessons.status', LessonModel::STATUS_PUBLISHED)
            ->countAllResults();

        return ['courses' => $courses, 'lessons' => $lessons];
    }

    /**
     * Prepares an admin listing query with author, lesson, and enrollment counts.
     * Call paginate() or findAll() on the returned model.
     *
     * @param string|null $search Matches title or slug
     * @param string|null $status One of self::STATUSES; anything else lists all
     */
    public function adminListing(?string $search = null, ?string $status = null): static
    {
        $courses     = $this->db->prefixTable('courses');
        $lessons     = $this->db->prefixTable('lessons');
        $enrollments = $this->db->prefixTable('enrollments');

        $this->select('courses.id, courses.title, courses.slug, courses.thumbnail, courses.price, courses.sale_price, courses.access_type, courses.external_url, courses.status, courses.sort_order, courses.created_at, courses.updated_at')
            ->select('users.name AS author_name')
            ->select("(SELECT COUNT(*) FROM {$lessons} WHERE {$lessons}.course_id = {$courses}.id) AS lesson_count", false)
            ->select("(SELECT COUNT(*) FROM {$enrollments} WHERE {$enrollments}.course_id = {$courses}.id) AS enrollment_count", false)
            ->join('users', 'users.id = courses.created_by', 'left');

        $search = trim((string) $search);

        if ($search !== '') {
            $this->groupStart()
                ->like('courses.title', $search)
                ->orLike('courses.slug', $search)
                ->groupEnd();
        }

        if (in_array($status, self::STATUSES, true)) {
            $this->where('courses.status', $status);
        }

        return $this->orderBy('courses.sort_order', 'ASC')
            ->orderBy('courses.id', 'ASC');
    }

    public function nextSortOrder(): int
    {
        $row = $this->selectMax('sort_order', 'max_order')->first();

        return (int) ($row['max_order'] ?? 0) + 1;
    }

    /**
     * Moves a course one position up or down in display order.
     */
    public function move(int $id, string $direction): bool
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            return false;
        }

        $rows = $this->builder()
            ->select('id')
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $ids   = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $index = array_search($id, $ids, true);

        if ($index === false) {
            return false;
        }

        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if (! isset($ids[$target])) {
            return false;
        }

        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

        $this->db->transStart();

        foreach ($ids as $position => $courseId) {
            $this->db->table($this->table)
                ->where('id', $courseId)
                ->update(['sort_order' => $position + 1]);
        }

        $this->db->transComplete();

        return $this->db->transStatus();
    }

    /**
     * @return array<string, int> Course count per status, plus 'all'
     */
    public function statusCounts(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $rows   = $this->builder()
            ->select('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['total'];
            }
        }

        return ['all' => array_sum($counts)] + $counts;
    }

    public function hasEnrollmentsOrOrders(int $courseId): bool
    {
        return $this->db->table('enrollments')->where('course_id', $courseId)->countAllResults() > 0
            || $this->db->table('order_items')->where('course_id', $courseId)->countAllResults() > 0;
    }

    /**
     * Whether a course is sold or promoted via an external payment / affiliate link.
     *
     * @param array<string, mixed> $course
     */
    public static function isExternal(array $course): bool
    {
        return ($course['access_type'] ?? self::ACCESS_FREE) === self::ACCESS_EXTERNAL;
    }

    /**
     * Returns the effective selling price for a course.
     *
     * @param array<string, mixed> $course
     */
    public function effectivePrice(array $course): float
    {
        if (($course['access_type'] ?? self::ACCESS_FREE) === self::ACCESS_FREE) {
            return 0.00;
        }

        if (isset($course['sale_price']) && $course['sale_price'] !== '' && $course['sale_price'] !== null) {
            return (float) $course['sale_price'];
        }

        return (float) ($course['price'] ?? 0.00);
    }
}
