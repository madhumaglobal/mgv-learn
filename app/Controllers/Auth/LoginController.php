<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Models\UserModel;
use App\Services\AuthResult;
use CodeIgniter\HTTP\RedirectResponse;

class LoginController extends BaseController
{
    public function studentForm(): string|RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        return $this->renderForm('student');
    }

    public function adminForm(): string
    {
        return $this->renderForm('admin');
    }

    public function studentAttempt(): RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        return $this->attempt('student');
    }

    public function adminAttempt(): RedirectResponse
    {
        return $this->attempt('admin');
    }

    private function renderForm(string $portal): string
    {
        $isAdmin = $portal === 'admin';

        return $this->render('auth/login', [
            'pageTitle'           => $isAdmin ? 'Admin Sign In' : 'Sign In',
            'portal'              => $portal,
            'formAction'          => url_to($isAdmin ? 'admin.login.attempt' : 'web.login.attempt'),
            'registrationEnabled' => ! $isAdmin && $this->settings->registrationEnabled(),
        ]);
    }

    private function attempt(string $portal): RedirectResponse
    {
        $formUrl = url_to($portal === 'admin' ? 'admin.login' : 'web.login');

        $rules = [
            'email'    => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[191]'],
            'password' => ['label' => 'Password', 'rules' => 'required|max_length[255]'],
        ];

        if (! $this->validateData((array) $this->request->getPost(), $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        $data     = $this->validator->getValidated();
        $email    = strtolower(trim((string) $data['email']));
        $ip       = $this->request->getIPAddress();
        $throttle = service('loginThrottle');

        $wait = $throttle->lockedFor($email, $ip);

        if ($wait > 0) {
            $minutes = (int) ceil($wait / 60);

            return $this->redirectWithInput(
                $formUrl,
                [],
                "Too many failed sign-in attempts. Please try again in {$minutes} minute(s)."
            );
        }

        $allowedRoles = $portal === 'admin' ? [UserModel::ROLE_ADMIN] : [];
        $result       = $this->auth->attempt($email, (string) $data['password'], $allowedRoles);

        if (! $result->succeeded()) {
            $throttle->recordFailure($email, $ip);

            $message = $result->status === AuthResult::INACTIVE
                ? 'This account is not active. Please contact the site administrator.'
                : 'Invalid email or password.';

            return $this->redirectWithInput($formUrl, [], $message);
        }

        $throttle->clear($email, $ip);

        return redirect()->to($this->auth->pullIntendedUrl($result->user))
            ->with('success', 'Welcome back, ' . $result->user['name'] . '.');
    }
}
