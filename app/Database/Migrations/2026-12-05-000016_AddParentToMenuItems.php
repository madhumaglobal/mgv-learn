<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Two-level header navigation: a menu item may have a parent item (a dropdown).
 * `parent_id` is NULL for top-level items.
 */
class AddParentToMenuItems extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('menu_items', [
            'parent_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
                'default'  => null,
                'after'    => 'id',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('menu_items', 'parent_id');
    }
}
