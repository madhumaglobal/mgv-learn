<?php

use App\Models\SettingModel;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\LoginThrottle;
use App\Services\UpdateCheckService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\Mock\MockCache;
use Config\Services;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class AuthenticationTest extends FeatureTestCase
{
    public function testLoginPagesRender(): void
    {
        $login = $this->get('/login');
        $login->assertOK();
        $login->assertSee('Sign in to your account');
        $adminLogin = $this->get('/admin/login');
        $adminLogin->assertOK();
        $adminLogin->assertSee('Admin sign in');
    }

    public function testStudentCanSignInAndIsRedirectedToStudentDashboard(): void
    {
        $student = $this->createUser(['email' => 'learner@example.com']);

        $result = $this->post('/login', ['email' => 'Learner@Example.com', 'password' => 'Password123']);

        $result->assertRedirectTo(url_to('student.dashboard'));
        $result->assertSessionHas(AuthService::SESSION_USER_ID, (int) $student['id']);
    }

    public function testInvalidPasswordIsRejectedWithGenericMessage(): void
    {
        $this->createUser(['email' => 'learner@example.com']);

        $result = $this->post('/login', ['email' => 'learner@example.com', 'password' => 'WrongPass1']);

        $result->assertRedirectTo(url_to('web.login'));
        $result->assertSessionHas('error', 'Invalid email or password.');
        $result->assertSessionMissing(AuthService::SESSION_USER_ID);
    }

    public function testFailedLoginNeverFlashesPasswordBackToSession(): void
    {
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'Secret123']);

        $oldInput = $_SESSION['_ci_old_input']['post'] ?? [];

        $this->assertSame('nobody@example.com', $oldInput['email'] ?? null);
        $this->assertArrayNotHasKey('password', $oldInput);
    }

    public function testStudentCannotSignInThroughAdminLogin(): void
    {
        $this->createUser(['email' => 'learner@example.com']);

        $result = $this->post('/admin/login', ['email' => 'learner@example.com', 'password' => 'Password123']);

        $result->assertRedirectTo(url_to('admin.login'));
        $result->assertSessionMissing(AuthService::SESSION_USER_ID);
    }

    public function testAdminCanSignInThroughAdminLogin(): void
    {
        $admin = $this->createUser(['email' => 'owner@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $result = $this->post('/admin/login', ['email' => 'owner@example.com', 'password' => 'Password123']);

        $result->assertRedirectTo(url_to('admin.dashboard'));
        $result->assertSessionHas(AuthService::SESSION_USER_ID, (int) $admin['id']);
    }

    public function testInactiveAccountCannotSignIn(): void
    {
        $this->createUser(['email' => 'paused@example.com', 'status' => UserModel::STATUS_SUSPENDED]);

        $result = $this->post('/login', ['email' => 'paused@example.com', 'password' => 'Password123']);

        $result->assertSessionHas('error', 'This account is not active. Please contact the site administrator.');
        $result->assertSessionMissing(AuthService::SESSION_USER_ID);
    }

    public function testRepeatedFailuresLockTheAccountEvenWithTheCorrectPassword(): void
    {
        $this->createUser(['email' => 'target@example.com']);

        for ($i = 0; $i < LoginThrottle::MAX_ATTEMPTS_PER_ACCOUNT; $i++) {
            $this->post('/login', ['email' => 'target@example.com', 'password' => 'WrongPass' . $i]);
        }

        $result = $this->post('/login', ['email' => 'target@example.com', 'password' => 'Password123']);

        $result->assertSessionMissing(AuthService::SESSION_USER_ID);
        $this->assertStringContainsString('Too many failed sign-in attempts', (string) $_SESSION['error']);
    }

    public function testLoginValidatesInput(): void
    {
        $result = $this->post('/login', ['email' => 'not-an-email', 'password' => '']);

        $result->assertRedirectTo(url_to('web.login'));
        $errors = $_SESSION['_ci_validation_errors'] ?? [];
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
    }

    public function testStudentRegistrationCreatesHashedAccountAndSignsIn(): void
    {
        $result = $this->post('/register', [
            'name'             => 'Meera Iyer',
            'email'            => 'Meera@Example.com',
            'password'         => 'Learning2026',
            'password_confirm' => 'Learning2026',
        ]);

        $user = model(UserModel::class)->findByEmail('meera@example.com');

        $this->assertNotNull($user);
        $this->assertSame(UserModel::ROLE_STUDENT, $user['role']);
        $this->assertNotSame('Learning2026', $user['password']);
        $this->assertTrue(password_verify('Learning2026', $user['password']));

        $result->assertRedirectTo(url_to('student.dashboard'));
        $result->assertSessionHas(AuthService::SESSION_USER_ID, (int) $user['id']);
    }

    public function testRegistrationRejectsInvalidInputAndDuplicateEmail(): void
    {
        $this->createUser(['email' => 'taken@example.com']);

        $result = $this->post('/register', [
            'name'             => 'X',
            'email'            => 'taken@example.com',
            'password'         => 'short',
            'password_confirm' => 'different',
        ]);

        $result->assertRedirectTo(url_to('web.register'));

        $errors = $_SESSION['_ci_validation_errors'] ?? [];
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
        $this->assertArrayHasKey('password_confirm', $errors);
        $this->assertArrayNotHasKey('password', $_SESSION['_ci_old_input']['post'] ?? []);
        $this->assertSame(1, model(UserModel::class)->countAllResults());
    }

    public function testRegistrationRequiresLetterAndNumberInPassword(): void
    {
        $this->post('/register', [
            'name'             => 'Valid Name',
            'email'            => 'new@example.com',
            'password'         => 'onlyletters',
            'password_confirm' => 'onlyletters',
        ]);

        $this->assertArrayHasKey('password', $_SESSION['_ci_validation_errors'] ?? []);
        $this->assertNull(model(UserModel::class)->findByEmail('new@example.com'));
    }

    public function testRegistrationIsBlockedWhenDisabledInSettings(): void
    {
        model(SettingModel::class)->setValue('registration_enabled', '0');

        $this->get('/register')->assertRedirectTo(url_to('web.login'));

        $this->post('/register', [
            'name'             => 'Blocked User',
            'email'            => 'blocked@example.com',
            'password'         => 'Password123',
            'password_confirm' => 'Password123',
        ])->assertRedirectTo(url_to('web.login'));

        $this->assertNull(model(UserModel::class)->findByEmail('blocked@example.com'));
    }

    public function testLogoutEndsTheSession(): void
    {
        $student = $this->createUser();

        $result = $this->actingAs($student)->post('/logout');

        $result->assertRedirectTo(url_to('web.login'));
        $result->assertSessionMissing(AuthService::SESSION_USER_ID);
    }

    public function testDashboardSidebarFooterIsMGVLms(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $dashboard = $this->actingAs($admin)->get('/admin');
        $dashboard->assertOK();
        $html = (string) $dashboard->getBody();
        $this->assertMatchesRegularExpression(
            '/<a href="' . preg_quote(url_to('web.home'), '/') . '" class="btn btn-outline-secondary[^"]*" target="_blank" rel="noopener noreferrer">/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<footer class="mgv-main-footer">[\s\S]*Build with <a href="' . preg_quote(service('vendorSupport')->vendor()['productUrl'], '/') . '"[^>]*>' . preg_quote(config(\Config\MGV::class)->appName, '/') . '<\/a>[\s\S]*Version ' . preg_quote(config(\Config\MGV::class)->version, '/') . '[\s\S]*<\/footer>/',
            $html
        );
        $this->assertSame(1, preg_match('/<footer class="mgv-main-footer">[\s\S]*?<\/footer>/', $html, $footer));
        $this->assertStringNotContainsString('available', $footer[0]);
        $this->assertStringContainsString('mgv-account-menu', $html);
        $this->assertStringContainsString('aria-label="Account menu for ' . $admin['name'] . '"', $html);
        $this->assertMatchesRegularExpression(
            '/mgv-account-menu[\s\S]*href="' . preg_quote(url_to('admin.profile'), '/') . '"[\s\S]*Profile[\s\S]*href="' . preg_quote(url_to('admin.settings'), '/') . '"[\s\S]*Settings[\s\S]*href="' . preg_quote(url_to('admin.password'), '/') . '"[\s\S]*Change password[\s\S]*action="' . preg_quote(url_to('web.logout'), '/') . '"[\s\S]*Logout/',
            $html
        );
        $this->assertSame(1, preg_match('/<button[^>]*mgv-account-menu__toggle[\s\S]*?<\/button>/', $html, $toggle));
        $this->assertStringContainsString($admin['name'], $toggle[0]);
        $this->assertStringNotContainsString($admin['email'], $toggle[0]);
        $this->assertSame(1, preg_match('/<aside class="mgv-sidebar[\s\S]*?<\/aside>/', $html, $sidebar));
        $this->assertStringNotContainsString('Settings', $sidebar[0]);
        $this->assertStringNotContainsString('Logout', $sidebar[0]);
        $this->assertStringNotContainsString('Build with', $sidebar[0]);
        $this->assertStringNotContainsString('Version', $sidebar[0]);
        $this->assertStringContainsString('href="' . url_to('admin.updates') . '"', $sidebar[0]);
        $this->assertStringNotContainsString('update available', $sidebar[0]);
        $this->assertStringNotContainsString('mgv-update-banner', $html);
    }

    public function testAdminUpdateNoticeStaysUntilTheReleaseIsInstalled(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);
        Services::injectMock('updateCheck', new UpdateCheckService(
            new MockCache(),
            static fn (): array => [
                'latest_version' => '9.9.9',
                'latest_release' => [
                    'version'   => '9.9.9',
                    'changelog' => 'Fixes the header.',
                ],
            ],
            '1.0.0'
        ));

        $dashboard = $this->actingAs($admin)->get('/admin');
        $dashboard->assertOK();
        $html = (string) $dashboard->getBody();

        $this->assertMatchesRegularExpression(
            '/<div class="mgv-update-banner" role="status">[\s\S]*MGV Learn 9\.9\.9 is ready to install[\s\S]*This site is currently on version 1\.1\.1\.[\s\S]*<a class="btn btn-sm btn-warning" href="' . preg_quote(url_to('admin.updates'), '/') . '">Review update<\/a>[\s\S]*<\/div>/',
            $html
        );
        $this->assertSame(1, preg_match('/<div class="mgv-update-banner"[\s\S]*?<\/div>/', $html, $banner));
        $this->assertStringNotContainsString('btn-close', $banner[0]);
        $this->assertMatchesRegularExpression(
            '/href="' . preg_quote(url_to('admin.updates'), '/') . '"[\s\S]*Updates[\s\S]*class="badge text-bg-warning rounded-pill ms-auto">1<span class="visually-hidden"> update available<\/span>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<footer class="mgv-main-footer">[\s\S]*<a class="mgv-main-footer__update" href="' . preg_quote(url_to('admin.updates'), '/') . '">Update to 9\.9\.9<\/a>[\s\S]*<\/footer>/',
            $html
        );

        $updates = $this->actingAs($admin)->get('/admin/updates');
        $updates->assertOK();
        $updatesHtml = (string) $updates->getBody();
        $updates->assertSee('MGV Learn 9.9.9 is ready to install');
        $updates->assertSee('Ready to install');
        $updates->assertSee('Currently installed');
        $updates->assertSee('Fixes the header.');
        $updates->assertSee('Update now');
        $updates->assertSee('installs 9.9.9');
        $updates->assertSee('the backup is restored');
        $this->assertStringNotContainsString('github', strtolower($updatesHtml));
        $this->assertStringContainsString('mgv-update-banner', $updatesHtml);

        $check = $this->actingAs($admin)->post('/admin/updates/check');
        $check->assertRedirectTo(url_to('admin.updates'));
        $check->assertSessionHas('success', 'Checked for a new release.');
    }

    public function testUpdatesPageShowsTheInstalledReleaseWhenNothingIsNewer(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $page = $this->actingAs($admin)->get('/admin/updates');
        $page->assertOK();
        $page->assertSee('latest release');
        $page->assertSee('Check again');
        $this->assertStringNotContainsString('mgv-update-banner', (string) $page->getBody());
    }

    public function testPublicHeaderAccountMenuHasDashboardSettingsAndLogout(): void
    {
        $admin = $this->createUser(['name' => 'Ada Admin', 'email' => 'ada@example.com', 'role' => UserModel::ROLE_ADMIN]);
        $adminPage = $this->actingAs($admin)->get('/');
        $adminPage->assertOK();
        $adminHtml = (string) $adminPage->getBody();
        $this->assertMatchesRegularExpression(
            '/mgv-account-menu[\s\S]*href="' . preg_quote(url_to('admin.dashboard'), '/') . '"[\s\S]*Dashboard[\s\S]*href="' . preg_quote(url_to('admin.profile'), '/') . '"[\s\S]*Profile[\s\S]*href="' . preg_quote(url_to('admin.settings'), '/') . '"[\s\S]*Settings[\s\S]*href="' . preg_quote(url_to('admin.password'), '/') . '"[\s\S]*Change password[\s\S]*action="' . preg_quote(url_to('web.logout'), '/') . '"[\s\S]*Logout/',
            $adminHtml
        );
        $this->assertSame(1, preg_match('/<button[^>]*mgv-account-menu__toggle[\s\S]*?<\/button>/', $adminHtml, $adminToggle));
        $this->assertStringNotContainsString($admin['email'], $adminToggle[0]);
        $this->assertStringNotContainsString('Sign out', $adminHtml);
        $this->assertStringNotContainsString('My learning', $adminHtml);
        $this->assertMatchesRegularExpression(
            '/<div class="dropdown mgv-account-menu mgv-public-account">[\s\S]*<\/div>\s*<\/div>\s*<\/nav>/',
            $adminHtml
        );
        $accountPos = strpos($adminHtml, 'mgv-public-account');
        $this->assertNotFalse($accountPos);
        $ctaPos = strpos($adminHtml, 'data-testid="header-cta"');
        if ($ctaPos !== false) {
            $this->assertLessThan($accountPos, $ctaPos);
        }

        $student = $this->createUser(['name' => 'Sam Student', 'email' => 'sam@example.com']);
        $studentPage = $this->actingAs($student)->get('/');
        $studentPage->assertOK();
        $studentHtml = (string) $studentPage->getBody();
        $this->assertMatchesRegularExpression(
            '/mgv-account-menu[\s\S]*href="' . preg_quote(url_to('student.dashboard'), '/') . '"[\s\S]*Dashboard[\s\S]*href="' . preg_quote(url_to('student.profile'), '/') . '"[\s\S]*Profile[\s\S]*href="' . preg_quote(url_to('student.profile') . '#password', '/') . '"[\s\S]*Change password[\s\S]*action="' . preg_quote(url_to('web.logout'), '/') . '"[\s\S]*Logout/',
            $studentHtml
        );
        $this->assertSame(1, preg_match('/<button[^>]*mgv-account-menu__toggle[\s\S]*?<\/button>/', $studentHtml, $studentToggle));
        $this->assertStringNotContainsString($student['email'], $studentToggle[0]);
        $this->assertStringNotContainsString(url_to('admin.settings'), $studentHtml);
    }

    public function testLogoutRequiresPost(): void
    {
        $student = $this->createUser();

        $this->expectException(PageNotFoundException::class);

        $this->actingAs($student)->get('/logout');
    }

    public function testSignedInUsersAreRedirectedAwayFromGuestPages(): void
    {
        $student = $this->createUser();
        $admin   = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $this->actingAs($student)->get('/login')->assertRedirectTo(url_to('student.dashboard'));
        $this->actingAs($student)->get('/register')->assertRedirectTo(url_to('student.dashboard'));
        $this->actingAs($admin)->get('/admin/login')->assertRedirectTo(url_to('admin.dashboard'));
    }

    public function testDeactivatedUserIsSignedOutOnNextRequest(): void
    {
        $student = $this->createUser();
        model(UserModel::class)->update($student['id'], ['status' => UserModel::STATUS_INACTIVE]);

        $this->actingAs($student)->get('/student')->assertRedirectTo(url_to('web.login'));
    }

    public function testUserIsReturnedToTheOriginallyRequestedPageAfterLogin(): void
    {
        $this->createUser(['email' => 'learner@example.com']);

        $this->get('/student/profile')->assertRedirectTo(url_to('web.login'));

        $result = $this->withSession()->post('/login', ['email' => 'learner@example.com', 'password' => 'Password123']);

        $result->assertRedirectTo(url_to('student.profile'));
    }
}
