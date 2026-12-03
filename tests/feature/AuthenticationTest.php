<?php

use App\Models\SettingModel;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\LoginThrottle;
use CodeIgniter\Exceptions\PageNotFoundException;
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

    public function testDashboardSidebarFooterIsPankhLms(): void
    {
        $admin = $this->createUser(['email' => 'boss@example.com', 'role' => UserModel::ROLE_ADMIN]);

        $dashboard = $this->actingAs($admin)->get('/admin');
        $dashboard->assertOK();
        $html = (string) $dashboard->getBody();
        $this->assertStringContainsString('pankh-sidebar__footer', $html);
        $this->assertStringContainsString('href="https://madhumaglobal.com"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertMatchesRegularExpression(
            '/Build with <a href="https:\/\/madhumaglobal.com"[^>]*>' . preg_quote(config(\Config\Pankh::class)->appName, '/') . '<\/a>/',
            $html
        );
        $this->assertStringNotContainsString('v0.1.0-dev', $html);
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
