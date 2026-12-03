<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\UploadException;
use App\Libraries\ProfilePhoto;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class ProfileController extends BaseController
{
    public function index(): string
    {
        return $this->render('admin/profile/index', [
            'pageTitle'    => 'Profile',
            'pageSubtitle' => 'Your name, email, and profile photo.',
            'activeNav'    => 'profile',
        ]);
    }

    public function update(): RedirectResponse
    {
        $formUrl = url_to('admin.profile');
        $userId  = (int) $this->auth->id();
        $users   = model(UserModel::class);
        $current = $users->find($userId);

        $post         = (array) $this->request->getPost();
        $post['name'] = trim((string) ($post['name'] ?? ''));

        $rules = [
            'name' => ['label' => 'Full name', 'rules' => 'required|string|min_length[2]|max_length[150]'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        $data = [
            'id'   => $userId,
            'name' => $post['name'],
        ];

        try {
            $avatar = (new ProfilePhoto())->resolve($this->request, $current);
        } catch (UploadException $exception) {
            return $this->redirectWithInput($formUrl, ['avatar' => $exception->getMessage()]);
        }

        if ($avatar !== ProfilePhoto::UNCHANGED) {
            $data['avatar'] = $avatar;
        }

        if (! $users->update($userId, $data)) {
            return $this->redirectWithInput($formUrl, $users->errors());
        }

        $this->auth->refresh();

        return redirect()->to($formUrl)->with('success', 'Your profile has been updated.');
    }
}
