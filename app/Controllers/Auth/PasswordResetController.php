<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Libraries\PasswordPolicy;
use App\Services\PasswordResetService;
use CodeIgniter\HTTP\RedirectResponse;

class PasswordResetController extends BaseController
{
    private const MAX_REQUESTS_PER_IP    = 5;
    private const MAX_REQUESTS_PER_EMAIL = 3;
    private const REQUEST_DECAY_SECONDS  = 900;

    private const GENERIC_SENT_MESSAGE = 'If an active account exists for that email address, a password reset link has been sent. The link expires in 60 minutes.';

    private PasswordResetService $resets;

    public function __construct()
    {
        $this->resets = service('passwordReset');
    }

    public function requestForm(): string|RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        return $this->render('auth/forgot_password', [
            'pageTitle'      => 'Reset Your Password',
            'mailConfigured' => $this->resets->isMailConfigured(),
        ]);
    }

    public function sendLink(): RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        $formUrl = url_to('web.password.forgot');

        if (! $this->resets->isMailConfigured()) {
            return redirect()->to($formUrl);
        }

        if (! $this->validateData((array) $this->request->getPost(), [
            'email' => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[191]'],
        ])) {
            return $this->redirectWithInput($formUrl);
        }

        $email    = strtolower(trim((string) $this->validator->getValidated()['email']));
        $limiter  = service('rateLimiter');
        $ipKey    = 'password-reset:ip:' . $this->request->getIPAddress();
        $emailKey = 'password-reset:email:' . $email;

        if ($limiter->tooManyAttempts($ipKey, self::MAX_REQUESTS_PER_IP)
            || $limiter->tooManyAttempts($emailKey, self::MAX_REQUESTS_PER_EMAIL)) {
            return $this->redirectWithInput($formUrl, [], 'Too many password reset requests. Please try again later.');
        }

        $limiter->hit($ipKey, self::REQUEST_DECAY_SECONDS);
        $limiter->hit($emailKey, self::REQUEST_DECAY_SECONDS);

        try {
            $this->resets->requestReset($email);
        } catch (\Throwable $e) {
            log_message('error', 'Password reset request failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput(
                $formUrl,
                [],
                'We could not send the reset email right now. Please try again later or contact the site administrator.'
            );
        }

        return redirect()->to($formUrl)->with('success', self::GENERIC_SENT_MESSAGE);
    }

    public function resetForm(string $token): string|RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        if (! $this->resets->isTokenValid($token)) {
            return $this->invalidToken();
        }

        return $this->render('auth/reset_password', [
            'pageTitle'  => 'Choose a New Password',
            'formAction' => url_to('web.password.update', $token),
        ]);
    }

    public function update(string $token): RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        if (! $this->resets->isTokenValid($token)) {
            return $this->invalidToken();
        }

        $formUrl = url_to('web.password.reset', $token);

        if (! $this->validateData((array) $this->request->getPost(), [
            'password'         => PasswordPolicy::rules('New password'),
            'password_confirm' => [
                'label'  => 'Confirm password',
                'rules'  => 'required|matches[password]',
                'errors' => ['matches' => 'The passwords do not match.'],
            ],
        ])) {
            return $this->redirectWithInput($formUrl);
        }

        $password = (string) $this->validator->getValidated()['password'];

        if (! $this->resets->resetPassword($token, $password)) {
            return $this->invalidToken();
        }

        return redirect()->route('web.login')
            ->with('success', 'Your password has been reset. You can now sign in with your new password.');
    }

    private function invalidToken(): RedirectResponse
    {
        return redirect()->route('web.password.forgot')
            ->with('error', 'This password reset link is invalid or has expired. Please request a new one.');
    }
}
