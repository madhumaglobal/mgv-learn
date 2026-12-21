<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Libraries\PasswordPolicy;
use App\Models\UserModel;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RedirectResponse;

class RegisterController extends BaseController
{
    private const MAX_ATTEMPTS_PER_IP = 10;
    private const DECAY_SECONDS       = 3600;

    public function form(): string|RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        if (! $this->settings->registrationEnabled()) {
            return $this->registrationClosed();
        }

        return $this->render('auth/register', [
            'pageTitle' => 'Create Your Account',
        ]);
    }

    public function store(): RedirectResponse
    {
        if (! $this->settings->studentLoginEnabled()) {
            return redirect()->route('web.home')
                ->with('info', 'Student sign-in is currently disabled.');
        }

        if (! $this->settings->registrationEnabled()) {
            return $this->registrationClosed();
        }

        $formUrl  = url_to('web.register');
        $limiter  = service('rateLimiter');
        $limitKey = 'register:ip:' . $this->request->getIPAddress();

        if ($limiter->tooManyAttempts($limitKey, self::MAX_ATTEMPTS_PER_IP)) {
            return $this->redirectWithInput($formUrl, [], 'Too many registration attempts. Please try again later.');
        }

        $limiter->hit($limitKey, self::DECAY_SECONDS);

        $rules = [
            'name'             => ['label' => 'Full name', 'rules' => 'required|string|min_length[2]|max_length[150]'],
            'email'            => [
                'label'  => 'Email',
                'rules'  => 'required|valid_email|max_length[191]|is_unique[users.email]',
                'errors' => ['is_unique' => 'An account with this email address already exists.'],
            ],
            'password'         => PasswordPolicy::rules(),
            'password_confirm' => [
                'label'  => 'Confirm password',
                'rules'  => 'required|matches[password]',
                'errors' => ['matches' => 'The passwords do not match.'],
            ],
        ];

        $post = (array) $this->request->getPost();

        if (isset($post['email']) && is_string($post['email'])) {
            $post['email'] = strtolower(trim($post['email']));
        }

        if (isset($post['name']) && is_string($post['name'])) {
            $post['name'] = trim($post['name']);
        }

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        $data  = $this->validator->getValidated();
        $users = model(UserModel::class);

        $userId = $users->insert([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => $data['password'],
            'role'     => UserModel::ROLE_STUDENT,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        if ($userId === false) {
            return $this->redirectWithInput($formUrl, $users->errors());
        }

        $user = $users->find($userId);
        Events::trigger('mgv.user.registered', $user);
        $this->auth->login($user);

        return redirect()->to($this->auth->pullIntendedUrl($user))
            ->with('success', 'Welcome to ' . $this->settings->get('site_name') . ', ' . $data['name'] . '!');
    }

    private function registrationClosed(): RedirectResponse
    {
        return redirect()->route('web.login')
            ->with('info', 'New account registration is currently closed.');
    }
}
