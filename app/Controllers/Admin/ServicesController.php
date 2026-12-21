<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

class ServicesController extends BaseController
{
    public function index(): RedirectResponse
    {
        return redirect()->to(url_to('admin.support'));
    }
}
