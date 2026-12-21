<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Removes leftover Apps and Themes tables after plugin installation was dropped.
 */
class DropAppsAndThemesTables extends Migration
{
    public function up(): void
    {
        $this->forge->dropTable('app_licenses', true);
        $this->forge->dropTable('apps', true);
        $this->forge->dropTable('theme_licenses', true);
        $this->forge->dropTable('themes', true);
    }

    public function down(): void
    {
        // Apps and Themes are no longer part of MGV Learn.
    }
}
