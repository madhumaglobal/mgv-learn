<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\UserModel;

class StudentController extends BaseController
{
    public function index(): string
    {
        $users = model(UserModel::class);

        return $this->render('admin/students/index', [
            'pageTitle'    => 'Students',
            'pageSubtitle' => 'Registered learner accounts.',
            'activeNav'    => 'students',
            'students'     => $users->studentListing()->paginate(20),
            'pager'        => $users->pager,
        ]);
    }
}
