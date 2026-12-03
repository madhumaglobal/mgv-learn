<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Admin-managed website content:
 * - pages:      custom public pages served at /p/{slug}
 * - menu_items: the public header navigation (seeded with the original four links)
 */
class CreatePagesAndMenuItems extends Migration
{
    public function up(): void
    {
        $attributes = $this->db->DBDriver === 'MySQLi'
            ? ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']
            : [];

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'title' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
            ],
            'slug' => [
                'type'       => 'VARCHAR',
                'constraint' => 160,
            ],
            'content' => [
                'type' => 'MEDIUMTEXT',
                'null' => true,
            ],
            'meta_description' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'draft',
            ],
            'show_in_footer' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('slug', 'uq_pages_slug');
        $this->forge->addKey(['status', 'show_in_footer'], false, false, 'idx_pages_status_footer');
        $this->forge->createTable('pages', true, $attributes);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'label' => [
                'type'       => 'VARCHAR',
                'constraint' => 60,
            ],
            'link_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
            ],
            'target' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'open_new_tab' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'is_visible' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'sort_order' => [
                'type'     => 'INT',
                'unsigned' => true,
                'default'  => 0,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('sort_order', false, false, 'idx_menu_items_sort');
        $this->forge->createTable('menu_items', true, $attributes);

        $now      = date('Y-m-d H:i:s');
        $defaults = [
            ['Home', 'web.home'],
            ['Courses', 'web.courses'],
            ['About', 'web.about'],
            ['Contact', 'web.contact'],
        ];

        foreach ($defaults as $index => [$label, $route]) {
            $this->db->table('menu_items')->insert([
                'label'        => $label,
                'link_type'    => 'route',
                'target'       => $route,
                'open_new_tab' => 0,
                'is_visible'   => 1,
                'sort_order'   => $index + 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('menu_items', true);
        $this->forge->dropTable('pages', true);
    }
}
