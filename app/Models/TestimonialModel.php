<?php

namespace App\Models;

use CodeIgniter\Model;

class TestimonialModel extends Model
{
    public const MEDIA_IMAGE = 'image';
    public const MEDIA_VIDEO = 'video';
    public const MEDIA_TYPES = [self::MEDIA_IMAGE, self::MEDIA_VIDEO];

    public const ORIENTATION_HORIZONTAL = 'horizontal';
    public const ORIENTATION_VERTICAL   = 'vertical';
    public const ORIENTATIONS           = [self::ORIENTATION_HORIZONTAL, self::ORIENTATION_VERTICAL];

    public const STATUS_PUBLISHED = 'published';
    public const STATUS_DRAFT     = 'draft';
    public const STATUSES         = [self::STATUS_PUBLISHED, self::STATUS_DRAFT];

    /** How many testimonials a public page renders before Load more. */
    public const HOME_SECTION_PAGE = 8;

    protected $table            = 'testimonials';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'author_name',
        'author_role',
        'course_name',
        'rating',
        'quote',
        'media_type',
        'image',
        'video_url',
        'video_file',
        'video_orientation',
        'status',
        'sort_order',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'author_name'       => 'permit_empty|string|min_length[2]|max_length[120]',
        'author_role'       => 'permit_empty|string|max_length[150]',
        'course_name'       => 'permit_empty|string|max_length[180]',
        'rating'            => 'permit_empty|is_natural_no_zero|less_than_equal_to[5]',
        'quote'             => 'permit_empty|string|max_length[3000]',
        'media_type'        => 'required|in_list[image,video]',
        'image'             => 'permit_empty|string|max_length[255]',
        'video_url'         => 'permit_empty|string|max_length[500]',
        'video_file'        => 'permit_empty|string|max_length[255]',
        'video_orientation' => 'required|in_list[horizontal,vertical]',
        'status'            => 'required|in_list[published,draft]',
        'sort_order'        => 'permit_empty|is_natural',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function published(): array
    {
        return $this->where('status', self::STATUS_PUBLISHED)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * Paginated published testimonials for the dedicated /testimonials page
     * and its infinite-scroll feed.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, hasMore: bool}
     */
    public function publishedPage(int $page, int $perPage = 10, ?string $mediaType = null): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $offset  = ($page - 1) * $perPage;

        $countBuilder = $this->db->table($this->table)->where('status', self::STATUS_PUBLISHED);
        $itemsBuilder = $this->db->table($this->table)->where('status', self::STATUS_PUBLISHED);

        if ($mediaType !== null && in_array($mediaType, self::MEDIA_TYPES, true)) {
            $countBuilder->where('media_type', $mediaType);
            $itemsBuilder->where('media_type', $mediaType);
        }

        $total = (int) $countBuilder->countAllResults();
        $items = $itemsBuilder
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        return [
            'items'   => $items,
            'total'   => $total,
            'page'    => $page,
            'perPage' => $perPage,
            'hasMore' => ($offset + count($items)) < $total,
        ];
    }

    /**
     * Split testimonials the way the before-footer section lays them out:
     * horizontal videos in one grid, images and vertical videos in the other.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return array{vertical: list<array<string, mixed>>, horizontal: list<array<string, mixed>>}
     */
    public static function partitionSection(array $items): array
    {
        $vertical   = [];
        $horizontal = [];

        foreach ($items as $item) {
            $isVideo      = ($item['media_type'] ?? '') === self::MEDIA_VIDEO;
            $isHorizontal = ($item['video_orientation'] ?? self::ORIENTATION_HORIZONTAL) === self::ORIENTATION_HORIZONTAL;

            if ($isVideo && $isHorizontal) {
                $horizontal[] = $item;
            } else {
                $vertical[] = $item;
            }
        }

        return ['vertical' => $vertical, 'horizontal' => $horizontal];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function adminListing(): array
    {
        return $this->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    public function nextSortOrder(): int
    {
        $row = $this->selectMax('sort_order', 'max_order')->first();

        return (int) ($row['max_order'] ?? 0) + 1;
    }

    /**
     * Moves a testimonial one position up or down in display order.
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

        foreach ($ids as $position => $itemId) {
            $this->db->table($this->table)
                ->where('id', $itemId)
                ->update(['sort_order' => $position + 1]);
        }

        $this->db->transComplete();

        return $this->db->transStatus();
    }
}
