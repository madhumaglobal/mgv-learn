<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\OrderModel;

class OrderController extends BaseController
{
    public function index(): string
    {
        $orders = model(OrderModel::class);

        return $this->render('admin/orders/index', [
            'pageTitle'    => 'Orders',
            'pageSubtitle' => 'Course purchases placed by students.',
            'activeNav'    => 'orders',
            'orders'       => $orders->adminListing()->paginate(20),
            'pager'        => $orders->pager,
        ]);
    }
}
