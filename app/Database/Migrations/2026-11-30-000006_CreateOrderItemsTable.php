<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateOrderItemsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'order_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'course_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'course_title' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
            ],
            'price' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'default'    => 0.00,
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
        $this->forge->addUniqueKey(['order_id', 'course_id'], 'uq_order_items_order_course');
        $this->forge->addKey('course_id', false, false, 'idx_order_items_course_id');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'RESTRICT');

        $attributes = $this->db->DBDriver === 'MySQLi'
            ? ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']
            : [];

        $this->forge->createTable('order_items', true, $attributes);
    }

    public function down(): void
    {
        $this->forge->dropTable('order_items', true);
    }
}
