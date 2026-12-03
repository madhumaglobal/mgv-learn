<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\AdminDashboardService;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $stats = new AdminDashboardService();

        return $this->render('admin/dashboard', [
            'pageTitle'         => 'Dashboard',
            'pageSubtitle'      => 'An overview of your courses, learners, and sales.',
            'activeNav'         => 'dashboard',
            'summary'           => $stats->summary(),
            'recentEnrollments' => $stats->recentEnrollments(),
            'recentOrders'      => $stats->recentOrders(),
        ]);
    }
}
