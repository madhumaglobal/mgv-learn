<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class LogoutController extends BaseController
{
    public function index(): RedirectResponse
    {
        $loginRoute = $this->auth->hasRole(UserModel::ROLE_ADMIN) ? 'admin.login' : 'web.login';

        $this->auth->logout();

        return redirect()->route($loginRoute)->with('success', 'You have been signed out.');
    }
}
