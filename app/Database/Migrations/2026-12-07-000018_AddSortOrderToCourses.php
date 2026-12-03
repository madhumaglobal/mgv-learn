<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds a manual display order (`sort_order`) to courses so admins can reorder
 * courses in the admin panel and control their order on the public site.
 */
class AddSortOrderToCourses extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('courses', [
            'sort_order' => [
                'type'       => 'INT',
                'unsigned'   => true,
                'default'    => 0,
                'after'      => 'is_featured',
            ],
        ]);

        $rows = $this->db->table('courses')
            ->select('id')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as $index => $row) {
            $this->db->table('courses')
                ->where('id', (int) $row['id'])
                ->update(['sort_order' => $index + 1]);
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('courses', 'sort_order');
    }
}
