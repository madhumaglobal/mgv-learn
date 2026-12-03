<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Root database seeder for Pankh LMS.
 *
 * Run with: php spark db:seed DatabaseSeeder
 *
 * - Always seeds default settings and initial admin (from env vars in production).
 * - Seeds sample courses outside production, and also during the web installer
 *   when PANKH_SEED_DEMO=1. A later production `spark db:seed` does not add them.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SettingsSeeder::class);
        $this->call(AdminUserSeeder::class);

        if (SampleDataSeeder::demoSeedEnabled()) {
            $this->call(SampleDataSeeder::class);
        }
    }
}
