<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds external payment / affiliate link fields to courses so courses can be
 * sold or promoted via an external URL without requiring the built-in payment
 * gateway or student login.
 */
class AddExternalLinkFieldsToCourses extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('courses', [
            'external_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'after'      => 'access_type',
            ],
            'external_button_text' => [
                'type'       => 'VARCHAR',
                'constraint' => 80,
                'null'       => true,
                'after'      => 'external_url',
            ],
            'external_new_tab' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
                'after'      => 'external_button_text',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('courses', [
            'external_url',
            'external_button_text',
            'external_new_tab',
        ]);
    }
}
