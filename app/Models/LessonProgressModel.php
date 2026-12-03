<?php

namespace App\Models;

use CodeIgniter\Model;

class LessonProgressModel extends Model
{
    protected $table            = 'lesson_progress';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'user_id',
        'course_id',
        'lesson_id',
        'is_completed',
        'completed_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'user_id'      => 'required|is_natural_no_zero',
        'course_id'    => 'required|is_natural_no_zero',
        'lesson_id'    => 'required|is_natural_no_zero',
        'is_completed' => 'required|in_list[0,1]',
        'completed_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
    ];

    public function markCompleted(int $userId, int $courseId, int $lessonId): bool
    {
        $now      = gmdate('Y-m-d H:i:s');
        $existing = $this->where('user_id', $userId)
            ->where('lesson_id', $lessonId)
            ->first();

        if ($existing !== null) {
            return (bool) $this->update($existing['id'], [
                'is_completed' => 1,
                'completed_at' => $existing['completed_at'] ?? $now,
            ]);
        }

        return $this->insert([
            'user_id'      => $userId,
            'course_id'    => $courseId,
            'lesson_id'    => $lessonId,
            'is_completed' => 1,
            'completed_at' => $now,
        ]) !== false;
    }

    public function markIncomplete(int $userId, int $lessonId): bool
    {
        $existing = $this->where('user_id', $userId)
            ->where('lesson_id', $lessonId)
            ->first();

        if ($existing === null) {
            return true;
        }

        return (bool) $this->update($existing['id'], [
            'is_completed' => 0,
            'completed_at' => null,
        ]);
    }

    /**
     * @return list<int> IDs of the user's completed lessons in a course
     */
    public function completedLessonIds(int $userId, int $courseId): array
    {
        $rows = $this->select('lesson_id')
            ->where('user_id', $userId)
            ->where('course_id', $courseId)
            ->where('is_completed', 1)
            ->findAll();

        return array_map('intval', array_column($rows, 'lesson_id'));
    }

    public function courseCompletionPercent(int $userId, int $courseId): float
    {
        $lessonModel = model(LessonModel::class);
        $total       = $lessonModel->where('course_id', $courseId)
            ->where('status', LessonModel::STATUS_PUBLISHED)
            ->countAllResults();

        if ($total === 0) {
            return 0.0;
        }

        $completed = $this->where('user_id', $userId)
            ->where('course_id', $courseId)
            ->where('is_completed', 1)
            ->countAllResults();

        return round(($completed / $total) * 100, 2);
    }
}
