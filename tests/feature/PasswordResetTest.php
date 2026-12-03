<?php

use App\Models\PasswordResetTokenModel;
use App\Models\UserModel;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class PasswordResetTest extends FeatureTestCase
{
    public function testForgotPasswordExplainsWhenMailIsNotConfigured(): void
    {
        config(Email::class)->fromEmail = '';

        $result = $this->get('/forgot-password');

        $result->assertOK();
        $result->assertSee('Password reset by email is not set up on this site yet.');
        $result->assertDontSee('name="email"');
    }

    public function testResetLinkIsEmailedAndPasswordCanBeChangedOnce(): void
    {
        $this->configureMail();
        $user = $this->createUser(['email' => 'learner@example.com']);

        $result = $this->post('/forgot-password', ['email' => 'learner@example.com']);
        $result->assertRedirectTo(url_to('web.password.forgot'));
        $result->assertSessionHas('success');

        $token = $this->tokenFromSentEmail();
        $this->assertSame(1, model(PasswordResetTokenModel::class)->where('user_id', $user['id'])->countAllResults());
        $this->assertNull(model(PasswordResetTokenModel::class)->where('token_hash', $token)->first(), 'Plain token must not be stored');

        $form = $this->get('/reset-password/' . $token);
        $form->assertOK();
        $form->assertSee('Choose a new password');

        $this->post('/reset-password/' . $token, [
            'password'         => 'FreshStart2026',
            'password_confirm' => 'FreshStart2026',
        ])->assertRedirectTo(url_to('web.login'));

        $stored = model(UserModel::class)->find($user['id']);
        $this->assertTrue(password_verify('FreshStart2026', $stored['password']));

        $this->get('/reset-password/' . $token)->assertRedirectTo(url_to('web.password.forgot'));
    }

    public function testUnknownEmailGetsTheSameResponseAndNoEmail(): void
    {
        $this->configureMail();

        $result = $this->post('/forgot-password', ['email' => 'ghost@example.com']);

        $result->assertRedirectTo(url_to('web.password.forgot'));
        $result->assertSessionHas('success');
        $this->assertEmpty(service('email')->archive);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $this->configureMail();
        $user  = $this->createUser();
        $token = service('passwordReset')->issueToken((int) $user['id']);

        model(PasswordResetTokenModel::class)
            ->where('user_id', $user['id'])
            ->set('expires_at', gmdate('Y-m-d H:i:s', time() - 60))
            ->update();

        $this->post('/reset-password/' . $token, [
            'password'         => 'FreshStart2026',
            'password_confirm' => 'FreshStart2026',
        ])->assertRedirectTo(url_to('web.password.forgot'));

        $this->assertTrue(password_verify('Password123', model(UserModel::class)->find($user['id'])['password']));
    }

    public function testMalformedTokenIsRejected(): void
    {
        $this->get('/reset-password/not-a-real-token')->assertRedirectTo(url_to('web.password.forgot'));
    }

    private function configureMail(): void
    {
        $config            = config(Email::class);
        $config->fromEmail = 'noreply@example.com';
        $config->fromName  = 'Pankh LMS';
        $config->protocol  = 'smtp';
        $config->SMTPHost  = 'smtp.example.com';

        Config\Services::injectMock('email', new MockEmail($config));
    }

    private function tokenFromSentEmail(): string
    {
        $archive = service('email')->archive;
        $this->assertNotEmpty($archive, 'Expected a reset email to be sent.');

        $this->assertMatchesRegularExpression('#reset-password/([a-f0-9]{64})#', (string) $archive['body']);
        preg_match('#reset-password/([a-f0-9]{64})#', (string) $archive['body'], $matches);

        return $matches[1];
    }
}
