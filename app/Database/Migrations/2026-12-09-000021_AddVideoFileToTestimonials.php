<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Stores an optional uploaded video file on a testimonial, alongside the
 * existing YouTube / Vimeo link.
 */
class AddVideoFileToTestimonials extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('testimonials', [
            'video_file' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'after'      => 'video_url',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('testimonials', 'video_file');
    }
}
