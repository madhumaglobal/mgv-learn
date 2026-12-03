<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\PasswordHasher;
use App\Libraries\PasswordPolicy;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class PasswordController extends BaseController
{
    public function index(): string
    {
        return $this->render('admin/password/index', [
            'pageTitle'    => 'Change password',
            'pageSubtitle' => 'Choose a new password for your admin account.',
        ]);
    }

    public function update(): RedirectResponse
    {
        $formUrl = url_to('admin.password');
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
