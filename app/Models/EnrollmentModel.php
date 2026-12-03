<?php

namespace App\Models;

use CodeIgniter\Model;

class EnrollmentModel extends Model
{
    public const TYPE_FREE     = 'free';
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_MANUAL   = 'manual';

    public const STATUS_ACTIVE    = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_REVOKED   = 'revoked';
    public const STATUS_COMPLETED = 'completed';

    protected $table            = 'enrollments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'user_id',
        'course_id',
        'order_id',
        'enrollment_type',
        'status',
        'enrolled_at',
        'last_lesson_id',
        'last_accessed_at',
    ];

    /**
     * Statuses that grant access to a course's lessons.
     */
    public const ACCESS_STATUSES = [self::STATUS_ACTIVE, self::STATUS_COMPLETED];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'user_id'         => 'required|is_natural_no_zero',
        'course_id'       => 'required|is_natural_no_zero',
        'order_id'        => 'permit_empty|is_natural_no_zero',
        'enrollment_type' => 'required|in_list[free,purchase,manual]',
        'status'          => 'required|in_list[active,suspended,revoked,completed]',
        'enrolled_at'     => 'required|valid_date[Y-m-d H:i:s]',
        'last_lesson_id'   => 'permit_empty|is_natural_no_zero',
        'last_accessed_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
    ];

    /**
     * @param array<string, mixed>|null $enrollment
     */
    public static function grantsAccess(?array $enrollment): bool
    {
        return $enrollment !== null && in_array($enrollment['status'], self::ACCESS_STATUSES, true);
    }

    public function findByUserAndCourse(int $userId, int $courseId): ?array
    {
        return $this->where('user_id', $userId)
            ->where('course_id', $courseId)
            ->first();
    }

    public function isEnrolled(int $userId, int $courseId): bool
    {
        return $this->where('user_id', $userId)
            ->where('course_id', $courseId)
            ->whereIn('status', self::ACCESS_STATUSES)
            ->countAllResults() > 0;
    }

    /**
     * Prepares an admin listing query joined with student, course, and order details.
     *
     * @param string|null $search Matches student name or email, or course title
     */
    public function adminListing(?string $search = null): static
    {
        $search = trim((string) $search);

        if ($search !== '') {
            $this->groupStart()
                ->like('users.name', $search)
                ->orLike('users.email', $search)
                ->orLike('courses.title', $search)
                ->groupEnd();
        }

        return $this->select('enrollments.id, enrollments.enrollment_type, enrollments.status, enrollments.enrolled_at, enrollments.last_accessed_at')
            ->select('users.name AS student_name, users.email AS student_email')
            ->select('courses.title AS course_title, orders.order_number')
            ->join('users', 'users.id = enrollments.user_id')
            ->join('courses', 'courses.id = enrollments.course_id')
            ->join('orders', 'orders.id = enrollments.order_id', 'left')
            ->orderBy('enrollments.enrolled_at', 'DESC')
            ->orderBy('enrollments.id', 'DESC');
    }

    /**
     * A student's enrollments with course details and lesson progress counts,
     * most recently studied first. Progress counts only published lessons.
     *
     * @return list<array<string, mixed>>
     */
    public function forStudentWithProgress(int $userId, ?int $limit = null): array
    {
        $enrollments = $this->db->prefixTable('enrollments');
        $lessons     = $this->db->prefixTable('lessons');
        $progress    = $this->db->prefixTable('lesson_progress');
        $published   = $this->db->escape(LessonModel::STATUS_PUBLISHED);

        $builder = $this->select('enrollments.id, enrollments.course_id, enrollments.enrollment_type, enrollments.status, enrollments.enrolled_at, enrollments.last_lesson_id, enrollments.last_accessed_at')
            ->select('courses.title AS course_title, courses.short_description AS course_summary, courses.slug AS course_slug, courses.thumbnail AS course_thumbnail, courses.status AS course_status')
            ->select(
                "(SELECT COUNT(*) FROM {$lessons} WHERE {$lessons}.course_id = {$enrollments}.course_id AND {$lessons}.status = {$published}) AS total_lessons",
                false
            )
            ->select(
                "(SELECT COUNT(*) FROM {$progress} INNER JOIN {$lessons} ON {$lessons}.id = {$progress}.lesson_id"
                . " WHERE {$progress}.user_id = {$enrollments}.user_id AND {$progress}.course_id = {$enrollments}.course_id"
                . " AND {$progress}.is_completed = 1 AND {$lessons}.status = {$published}) AS completed_lessons",
                false
            )
            ->join('courses', 'courses.id = enrollments.course_id')
            ->where('enrollments.user_id', $userId)
            ->orderBy("{$enrollments}.last_accessed_at IS NULL", 'ASC', false)
            ->orderBy('enrollments.last_accessed_at', 'DESC')
            ->orderBy('enrollments.enrolled_at', 'DESC')
            ->orderBy('enrollments.id', 'DESC');

        $rows = $limit === null ? $builder->findAll() : $builder->findAll($limit);

        return array_map(static function (array $row): array {
            $total     = (int) $row['total_lessons'];
            $completed = min((int) $row['completed_lessons'], $total);

            $row['total_lessons']     = $total;
            $row['completed_lessons'] = $completed;
            $row['progress_percent']  = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
            $row['can_learn']         = in_array($row['status'], self::ACCESS_STATUSES, true)
                && $row['course_status'] === CourseModel::STATUS_PUBLISHED;

            return $row;
        }, $rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return $this->where('user_id', $userId)
            ->orderBy('enrolled_at', 'DESC')
            ->findAll();
    }
}
