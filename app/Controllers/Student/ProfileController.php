<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Exceptions\UploadException;
use App\Libraries\PasswordHasher;
use App\Libraries\PasswordPolicy;
use App\Libraries\ProfilePhoto;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class ProfileController extends BaseController
{
    public function index(): string
    {
        return $this->render('student/profile/index', [
            'pageTitle'    => 'My Profile',
            'pageSubtitle' => 'Manage your account details and password.',
            'activeNav'    => 'profile',
        ]);
    }

    public function update(): RedirectResponse
    {
        $formUrl = url_to('student.profile');
        $userId  = (int) $this->auth->id();
        $users   = model(UserModel::class);
        $current = $users->find($userId);

        $post          = (array) $this->request->getPost();
        $post['name']  = trim((string) ($post['name'] ?? ''));
        $post['email'] = strtolower(trim((string) ($post['email'] ?? '')));

        $emailChanged = $post['email'] !== $current['email'];

        $rules = [
            'name'  => ['label' => 'Full name', 'rules' => 'required|string|min_length[2]|max_length[150]'],
            'email' => [
                'label'  => 'Email',
                'rules'  => "required|valid_email|max_length[191]|is_unique[users.email,id,{$userId}]",
                'errors' => ['is_unique' => 'An account with this email address already exists.'],
            ],
        ];

        if ($emailChanged) {
            $rules['email_password'] = [
                'label'  => 'Current password',
                'rules'  => 'required',
                'errors' => ['required' => 'Enter your current password to change your email address.'],
            ];
        }

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        if ($emailChanged && ! (new PasswordHasher())->verify((string) $post['email_password'], (string) $current['password'])) {
            return $this->redirectWithInput($formUrl, ['email_password' => 'Your current password is incorrect.']);
        }

        $data = [
            'id'    => $userId,
            'name'  => $post['name'],
            'email' => $post['email'],
        ];

        try {
            $avatar = (new ProfilePhoto())->resolve($this->request, $current);
        } catch (UploadException $exception) {
            return $this->redirectWithInput($formUrl, ['avatar' => $exception->getMessage()]);
        }

        if ($avatar !== ProfilePhoto::UNCHANGED) {
            $data['avatar'] = $avatar;
        }

        $updated = $users->update($userId, $data);

        if (! $updated) {
            return $this->redirectWithInput($formUrl, $users->errors());
        }

        $this->auth->refresh();

        return redirect()->to($formUrl)->with('success', 'Your profile has been updated.');
    }

    public function updatePassword(): RedirectResponse
    {
        $formUrl = url_to('student.profile') . '#password';
        $userId  = (int) $this->auth->id();
        $users   = model(UserModel::class);
        $current = $users->find($userId);

        $rules = [
            'current_password' => ['label' => 'Current password', 'rules' => 'required'],
            'password'         => PasswordPolicy::rules('New password'),
            'password_confirm' => [
                'label'  => 'Confirm new password',
                'rules'  => 'required|matches[password]',
                'errors' => ['matches' => 'The passwords do not match.'],
            ],
        ];

        if (! $this->validateData((array) $this->request->getPost(), $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        $data = $this->validator->getValidated();

        if (! (new PasswordHasher())->verify((string) $data['current_password'], (string) $current['password'])) {
            return $this->redirectWithInput($formUrl, ['current_password' => 'Your current password is incorrect.']);
        }

        $updated = $users->update($userId, [
            'id'       => $userId,
            'password' => $data['password'],
        ]);

        if (! $updated) {
            return $this->redirectWithInput($formUrl, $users->errors());
        }

        session()->regenerate(true);

        return redirect()->to($formUrl)->with('success', 'Your password has been changed.');
    }
}
