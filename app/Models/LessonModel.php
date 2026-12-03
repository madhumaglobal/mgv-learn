<?php

namespace App\Models;

use CodeIgniter\Model;

class LessonModel extends Model
{
    public const TYPE_TEXT  = 'text';
    public const TYPE_VIDEO = 'video';
    public const TYPE_PDF   = 'pdf';

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';

    public const TYPES = [self::TYPE_TEXT, self::TYPE_VIDEO, self::TYPE_PDF];

    protected $table            = 'lessons';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'course_id',
        'section_id',
        'title',
        'slug',
        'lesson_type',
        'content',
        'video_url',
        'attachment',
        'duration',
        'sort_order',
        'is_preview',
        'status',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'course_id'   => 'required|is_natural_no_zero',
        'section_id'  => 'required|is_natural_no_zero',
        'title'       => 'required|string|min_length[2]|max_length[200]',
        'slug'        => 'required|regex_match[/^[a-z0-9]+(?:-[a-z0-9]+)*$/]|min_length[2]|max_length[220]',
        'lesson_type' => 'required|in_list[text,video,pdf]',
        'content'     => 'permit_empty|string',
        'video_url'   => 'permit_empty|max_length[500]|supported_video_url',
        'attachment'  => 'permit_empty|string|max_length[255]',
        'duration'    => 'required|is_natural',
        'sort_order'  => 'required|is_natural',
        'is_preview'  => 'required|in_list[0,1]',
        'status'      => 'required|in_list[draft,published]',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function forSection(int $sectionId): array
    {
        return $this->where('section_id', $sectionId)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forCourse(int $courseId, bool $publishedOnly = false): array
    {
        $builder = $this->where('course_id', $courseId);

        if ($publishedOnly) {
            $builder->where('status', self::STATUS_PUBLISHED);
        }

        return $builder->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }
}
