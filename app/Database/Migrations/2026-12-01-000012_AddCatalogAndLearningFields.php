<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds homepage curation and "continue learning" state:
 * - courses.is_featured / courses.published_at
 * - enrollments.last_lesson_id / enrollments.last_accessed_at
 */
class AddCatalogAndLearningFields extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('courses', [
            'is_featured' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'after'      => 'status',
            ],
            'published_at' => [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'is_featured',
            ],
        ]);

        $this->forge->addColumn('enrollments', [
            'last_lesson_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
                'after'    => 'enrolled_at',
            ],
            'last_accessed_at' => [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'last_lesson_id',
            ],
        ]);

        $this->db->table('courses')
            ->set('published_at', 'COALESCE(updated_at, created_at)', false)
            ->where('status', 'published')
            ->update();
    }

    public function down(): void
    {
        $this->forge->dropColumn('enrollments', ['last_lesson_id', 'last_accessed_at']);
        $this->forge->dropColumn('courses', ['is_featured', 'published_at']);
    }
}
