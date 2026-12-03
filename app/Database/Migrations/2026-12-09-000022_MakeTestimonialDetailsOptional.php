<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Learner name and star rating are optional. Image and video stay required
 * in the admin form, not as database constraints.
 */
class MakeTestimonialDetailsOptional extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('testimonials', [
            'author_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
            ],
            'rating' => [
                'type'     => 'TINYINT',
                'unsigned' => true,
                'null'     => true,
            ],
        ]);
    }

    public function down(): void
    {
        $this->db->table('testimonials')
            ->where('author_name', null)
            ->update(['author_name' => 'Learner']);

        $this->db->table('testimonials')
            ->where('rating', null)
            ->update(['rating' => 5]);

        $this->forge->modifyColumn('testimonials', [
            'author_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => false,
            ],
            'rating' => [
                'type'       => 'TINYINT',
                'unsigned'   => true,
                'null'       => false,
                'default'    => 5,
            ],
        ]);
    }
}
