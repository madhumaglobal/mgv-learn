<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds a per-page `show_testimonials` toggle to custom pages and courses so
 * admins can hide the before-footer testimonials section on individual pages.
 */
class AddShowTestimonialsToPagesAndCourses extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('pages', [
            'show_testimonials' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'default'    => 1,
                'after'      => 'show_in_footer',
            ],
        ]);

        $this->forge->addColumn('courses', [
            'show_testimonials' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'default'    => 1,
                'after'      => 'is_featured',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('pages', 'show_testimonials');
        $this->forge->dropColumn('courses', 'show_testimonials');
    }
}
