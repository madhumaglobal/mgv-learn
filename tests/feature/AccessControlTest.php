<?php

use App\Database\Seeds\DatabaseSeeder;
use App\Models\PaymentModel;
use App\Models\SettingModel;
use App\Models\UserModel;
use App\Services\AuthService;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class AccessControlTest extends FeatureTestCase
{
    private const ADMIN_PAGES = [
        '/admin',
        '/admin/courses',
        '/admin/students',
        '/admin/enrollments',
        '/admin/orders',
        '/admin/payments',
        '/admin/settings',
        '/admin/password',
        '/admin/blog',
        '/admin/profile',
        '/admin/updates',
        '/admin/support',
        '/admin/support/tickets/new',
        '/admin/support/callback',
        '/admin/services',
        '/admin/license',
    ];

    private const STUDENT_PAGES = [
        '/student',
        '/student/courses',
        '/student/profile',
    ];

    public function testGuestsAreSentToTheMatchingLoginPage(): void
    {
        foreach (self::ADMIN_PAGES as $path) {
            $this->get($path)->assertRedirectTo(url_to('admin.login'));
        }

        foreach (self::STUDENT_PAGES as $path) {
            $this->get($path)->assertRedirectTo(url_to('web.login'));
        }
    }

    public function testGuestsCannotSubmitProtectedForms(): void
    {
        $this->post('/admin/settings', ['site_name' => 'Hijacked'])->assertRedirectTo(url_to('admin.login'));
        $this->post('/admin/updates/check')->assertRedirectTo(url_to('admin.login'));
        $this->post('/admin/updates/install')->assertRedirectTo(url_to('admin.login'));
        $this->post('/admin/support/login', ['email' => 'x@example.com', 'password' => 'hijacked-password'])
            ->assertRedirectTo(url_to('admin.login'));
        $this->post('/admin/support/tickets', ['type' => 'support', 'subject' => 'Hijacked', 'message' => 'Please ignore this ticket.'])
            ->assertRedirectTo(url_to('admin.login'));
        $this->post('/admin/profile', ['name' => 'Hijacked'])->assertRedirectTo(url_to('admin.login'));
        $this->post('/admin/license', ['license_key' => 'MGVL-HIJACKED-KEY'])->assertRedirectTo(url_to('admin.login'));
        $this->post('/admin/license/remove')->assertRedirectTo(url_to('admin.login'));
        $this->post('/student/profile', ['name' => 'Hijacked'])->assertRedirectTo(url_to('web.login'));
    }

    public function testStudentsCanNeverReachAdminPages(): void
    {
        $student = $this->createUser();

        foreach (self::ADMIN_PAGES as $path) {
            $result = $this->actingAs($student)->get($path);

            $result->assertRedirectTo(url_to('student.dashboard'));
            $result->assertSessionHas('error', 'You do not have permission to access that page.');
        }

        $this->actingAs($student)
            ->post('/admin/settings', ['site_name' => 'Hijacked', 'default_currency' => 'USD', 'registration_enabled' => '1'])
            ->assertRedirectTo(url_to('student.dashboard'));

        $this->actingAs($student)
            ->post('/admin/updates/install')
            ->assertRedirectTo(url_to('student.dashboard'));

        $this->actingAs($student)
            ->post('/admin/support/tickets', ['type' => 'support', 'subject' => 'Hijacked', 'message' => 'Please ignore this ticket.'])
            ->assertRedirectTo(url_to('student.dashboard'));

        $this->actingAs($student)
            ->post('/admin/license', ['license_key' => 'MGVL-HIJACKED-KEY'])
            ->assertRedirectTo(url_to('student.dashboard'));

        $this->assertNotSame('Hijacked', model(SettingModel::class)->getValue('site_name'));
    }

    public function testAdminsAreKeptOutOfTheStudentPortal(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        foreach (self::STUDENT_PAGES as $path) {
            $this->actingAs($admin)->get($path)->assertRedirectTo(url_to('admin.dashboard'));
        }
    }

    public function testAdminPagesRenderWithRealDataAndNoSecrets(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = model(UserModel::class)->where('role', UserModel::ROLE_ADMIN)->first();

        foreach (self::ADMIN_PAGES as $path) {
            $result = $this->actingAs($admin)->get($path);
            $result->assertOK();

            $body = $result->getBody();
            $this->assertStringNotContainsString('$argon2', $body, "Password hash leaked on {$path}");
            $this->assertStringNotContainsString('$2y$', $body, "Password hash leaked on {$path}");
            $this->assertStringNotContainsString('gateway_status', $body, "Payment response leaked on {$path}");
        }
    }

    public function testAdminDashboardShowsDatabaseBackedMetrics(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = model(UserModel::class)->where('role', UserModel::ROLE_ADMIN)->first();

        $result = $this->actingAs($admin)->get('/admin');

        $result->assertOK();
                // Seeded data: 2 courses (both published), 1 student, 2 enrollments, 1 paid order of 49.00.
        $result->assertSee('Total courses');
        $result->assertSee('49.00');
        $result->assertSee('Aarav Sharma');
    }

    public function testRevenueExcludesUnpaidAndRefundedOrders(): void
    {
        $this->seed(DatabaseSeeder::class);

        $student = model(UserModel::class)->findByEmail('student@mgvlms.local');
        $db      = db_connect();

        foreach (['pending' => '100.00', 'refunded' => '200.00', 'failed' => '300.00'] as $status => $total) {
            $db->table('orders')->insert([
                'order_number'   => 'TEST-' . strtoupper($status),
                'user_id'        => $student['id'],
                'subtotal'       => $total,
                'discount'       => '0.00',
                'total'          => $total,
                'currency'       => 'USD',
                'payment_status' => $status,
                'order_status'   => 'pending',
                'created_at'     => gmdate('Y-m-d H:i:s'),
                'updated_at'     => gmdate('Y-m-d H:i:s'),
            ]);
        }

        $revenue = (new App\Services\AdminDashboardService())->revenueByCurrency();

        $this->assertCount(1, $revenue);
        $this->assertSame('USD', $revenue[0]['currency']);
        $this->assertEqualsWithDelta(49.00, $revenue[0]['amount'], 0.001);
    }

    public function testPaymentListingNeverSelectsGatewayPayload(): void
    {
        $this->seed(DatabaseSeeder::class);

        $rows = model(PaymentModel::class)->adminListing()->findAll();

        $this->assertNotEmpty($rows);
        $this->assertArrayNotHasKey('payment_response', $rows[0]);
    }

    public function testStudentListingNeverSelectsPasswordHashes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $rows = model(UserModel::class)->studentListing()->findAll();

        $this->assertNotEmpty($rows);
        $this->assertArrayNotHasKey('password', $rows[0]);
    }

    public function testAdminCanUpdateSettings(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $result = $this->actingAs($admin)->post('/admin/settings', [
            'site_name'            => 'Acme Academy',
            'site_tagline'         => 'Learn with Acme',
            'default_currency'     => 'inr',
            'support_email'        => 'help@acme.test',
            'registration_enabled' => '0',
        ]);

        $result->assertRedirectTo(url_to('admin.settings'));

        $settings = model(SettingModel::class);
        $this->assertSame('Acme Academy', $settings->getValue('site_name'));
        $this->assertSame('INR', $settings->getValue('default_currency'));
        $this->assertSame('0', $settings->getValue('registration_enabled'));
    }

    public function testSettingsValidationRejectsBadInput(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $this->actingAs($admin)->post('/admin/settings', [
            'site_name'            => '',
            'default_currency'     => 'DOLLARS',
            'support_email'        => 'not-an-email',
            'registration_enabled' => '1',
        ])->assertRedirectTo(url_to('admin.settings'));

        $errors = $_SESSION['_ci_validation_errors'] ?? [];
        $this->assertArrayHasKey('site_name', $errors);
        $this->assertArrayHasKey('default_currency', $errors);
        $this->assertArrayHasKey('support_email', $errors);
    }

    public function testStudentPagesShowOnlyTheirOwnEnrollmentsAndProgress(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = model(UserModel::class)->findByEmail('student@mgvlms.local');
        $other   = $this->createUser(['name' => 'Other Learner', 'email' => 'other@example.com']);

        $dashboard = $this->actingAs($student)->get('/student');
        $dashboard->assertOK();
        $dashboard->assertSee('Getting Started with MGV Learn');
        $dashboard->assertSee('1 of 2 lessons');
        $dashboard->assertSee('50%');

        $courses = $this->actingAs($student)->get('/student/courses');
        $courses->assertOK();
        $courses->assertSee('Modern PHP &amp; CodeIgniter 4');

        $otherCourses = $this->actingAs($other)->get('/student/courses');
        $otherCourses->assertOK();
        $otherCourses->assertDontSee('Getting Started with MGV Learn');
        $otherCourses->assertSee('No courses yet');
    }

    public function testUserContentIsEscapedInViews(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);
        $this->createUser(['name' => '<script>alert(1)</script>', 'email' => 'xss@example.com']);

        $result = $this->actingAs($admin)->get('/admin/students');

        $result->assertOK();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $result->getBody());
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $result->getBody());
    }

    public function testStudentCanUpdateProfileName(): void
    {
        $student = $this->createUser(['name' => 'Old Name', 'email' => 'me@example.com']);

        $this->actingAs($student)
            ->post('/student/profile', ['name' => 'New Name', 'email' => 'me@example.com'])
            ->assertRedirectTo(url_to('student.profile'));

        $this->assertSame('New Name', model(UserModel::class)->find($student['id'])['name']);
    }

    public function testChangingEmailRequiresCurrentPassword(): void
    {
        $student = $this->createUser(['email' => 'me@example.com']);

        $this->actingAs($student)->post('/student/profile', [
            'name'           => 'Test Student',
            'email'          => 'new@example.com',
            'email_password' => 'WrongPassword1',
        ]);

        $this->assertArrayHasKey('email_password', $_SESSION['_ci_validation_errors'] ?? []);
        $this->assertSame('me@example.com', model(UserModel::class)->find($student['id'])['email']);

        $this->actingAs($student)->post('/student/profile', [
            'name'           => 'Test Student',
            'email'          => 'new@example.com',
            'email_password' => 'Password123',
        ]);

        $this->assertSame('new@example.com', model(UserModel::class)->find($student['id'])['email']);
    }

    public function testStudentCanChangePasswordWithCurrentPassword(): void
    {
        $student = $this->createUser(['email' => 'me@example.com']);

        $this->actingAs($student)->post('/student/profile/password', [
            'current_password' => 'Wrong12345',
            'password'         => 'BrandNew2026',
            'password_confirm' => 'BrandNew2026',
        ]);
        $this->assertArrayHasKey('current_password', $_SESSION['_ci_validation_errors'] ?? []);

        $this->actingAs($student)->post('/student/profile/password', [
            'current_password' => 'Password123',
            'password'         => 'BrandNew2026',
            'password_confirm' => 'BrandNew2026',
        ]);

        $stored = model(UserModel::class)->find($student['id']);
        $this->assertTrue(password_verify('BrandNew2026', $stored['password']));
        $this->assertSame((int) $student['id'], $_SESSION[AuthService::SESSION_USER_ID] ?? null);
    }

    public function testAdminCanChangePasswordWithCurrentPassword(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $page = $this->actingAs($admin)->get('/admin/password');
        $page->assertOK();
        $page->assertSee('Change password');

        $this->actingAs($admin)->post('/admin/password', [
            'current_password' => 'Wrong12345',
            'password'         => 'BrandNew2026',
            'password_confirm' => 'BrandNew2026',
        ]);
        $this->assertArrayHasKey('current_password', $_SESSION['_ci_validation_errors'] ?? []);

        $this->actingAs($admin)->post('/admin/password', [
            'current_password' => 'Password123',
            'password'         => 'BrandNew2026',
            'password_confirm' => 'BrandNew2026',
        ])->assertRedirectTo(url_to('admin.password'));

        $stored = model(UserModel::class)->find($admin['id']);
        $this->assertTrue(password_verify('BrandNew2026', $stored['password']));
    }

    public function testAppsAndThemesAdminPagesAreRemoved(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $missing = 0;

        foreach (['/admin/apps', '/admin/apps/add', '/admin/themes', '/admin/themes/add'] as $path) {
            try {
                $this->actingAs($admin)->get($path);
                $this->fail($path.' should not be routable.');
            } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
                $missing++;
            }
        }

        $this->assertSame(4, $missing);

        $dashboard = $this->actingAs($admin)->get('/admin');
        $dashboard->assertOK();
        $dashboard->assertDontSee('/admin/apps');
        $dashboard->assertDontSee('/admin/themes');
        $dashboard->assertDontSee('/admin/services');
        $dashboard->assertDontSee('marketplace');
    }
}
