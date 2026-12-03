<?php

namespace App\Database\Seeds;

use App\Models\SettingModel;
use App\Services\SettingsService;
use CodeIgniter\Database\Seeder;

/**
 * Seeds default platform settings idempotently.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = model(SettingModel::class);

        foreach (SettingsService::defaults() as $key => $value) {
            if ($settings->getValue($key) === null) {
                $settings->setValue($key, $value);
            }
        }
    }
}
