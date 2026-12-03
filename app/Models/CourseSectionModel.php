<?php

namespace App\Models;

use CodeIgniter\Model;

class CourseSectionModel extends Model
{
    protected $table            = 'course_sections';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'course_id',
        'title',
        'description',
        'sort_order',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'course_id'   => 'required|is_natural_no_zero',
        'title'       => 'required|string|min_length[2]|max_length[200]',
        'description' => 'permit_empty|string',
        'sort_order'  => 'required|is_natural',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function forCourse(int $courseId): array
    {
        return $this->where('course_id', $courseId)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }
}
