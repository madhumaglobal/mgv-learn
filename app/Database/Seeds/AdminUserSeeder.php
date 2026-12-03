<?php

namespace App\Database\Seeds;

use App\Models\UserModel;
use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Seeds the initial administrator account from environment variables.
 *
 * Security policy:
 * - Admin credentials are NEVER hardcoded for production.
 * - In `production`, `PANKH_ADMIN_EMAIL` and `PANKH_ADMIN_PASSWORD` (min 12 chars)
 *   must be supplied via environment variables or the seeder aborts.
 * - In `development` / `testing`, environment variables are still preferred;
 *   if omitted, local-only fallback values are used only outside production.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $users = model(UserModel::class);

        $name     = trim((string) env('PANKH_ADMIN_NAME', ''));
        $email    = strtolower(trim((string) env('PANKH_ADMIN_EMAIL', '')));
        $password = (string) env('PANKH_ADMIN_PASSWORD', '');

        if (ENVIRONMENT === 'production') {
            if ($email === '' || $password === '') {
                throw new RuntimeException(
                    'Refusing to seed admin user in production without PANKH_ADMIN_EMAIL and PANKH_ADMIN_PASSWORD environment variables.'
                );
            }

            if (strlen($password) < 12 || preg_match('/^(?=.*[A-Za-z])(?=.*\d).+$/', $password) !== 1) {
                throw new RuntimeException(
                    'PANKH_ADMIN_PASSWORD must be at least 12 characters and include at least one letter and one number in production.'
                );
            }
        } else {
            $name     = $name !== '' ? $name : 'Pankh Administrator';
            $email    = $email !== '' ? $email : 'admin@pankhlms.local';
            $password = $password !== '' ? $password : 'ChangeMe!Dev123';
        }

        if ($name === '') {
            $name = 'Administrator';
        }

        if ($users->findByEmail($email) !== null) {
            return;
        }

        $inserted = $users->insert([
            'name'     => $name,
            'email'    => $email,
            'password' => $password,
            'role'     => UserModel::ROLE_ADMIN,
            'status'   => UserModel::STATUS_ACTIVE,
        ]);

        if ($inserted === false) {
            throw new RuntimeException(
                'Failed to seed initial admin user: ' . implode(' ', $users->errors())
            );
        }
    }
}
