<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\PaymentModel;
use App\Models\UserModel;
use App\Models\WebhookEventModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class PaymentController extends BaseController
{
    public function index(): string
    {
        $payments = model(PaymentModel::class);
        $search   = mb_substr(trim((string) $this->request->getGet('q')), 0, PaymentModel::ADMIN_SEARCH_MAX);
        $status   = (string) $this->request->getGet('status');
        $status   = in_array($status, PaymentModel::STATUSES, true) ? $status : '';
        $gateway  = service('payments')->default();

        return $this->render('admin/payments/index', [
            'pageTitle'    => 'Payments',
            'pageSubtitle' => 'Gateway payments recorded against orders.',
            'activeNav'    => 'payments',
            'payments'     => $payments->adminListing($search, $status)->paginate(20),
            'pager'        => $payments->pager,
            'search'       => $search,
            'status'       => $status,
            'gatewayLabel' => $gateway->label(),
            'gatewayState' => $gateway->configurationStatus(),
            'webhookUrl'   => url_to('webhooks.receive', $gateway->name()),
            'events'       => $gateway->supportedWebhookEvents(),
        ]);
    }

    public function show(int $id): string
    {
        $payment = model(PaymentModel::class)->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $order   = model(OrderModel::class)->find((int) $payment['order_id']) ?? throw PageNotFoundException::forPageNotFound();
        $user    = model(UserModel::class)->select('id, name, email')->find((int) $order['user_id']);

        return $this->render('admin/payments/show', [
            'pageTitle'     => 'Payment #' . $payment['id'],
            'pageSubtitle'  => 'Order ' . $order['order_number'],
            'activeNav'     => 'payments',
            'payment'       => $payment,
            'metadata'      => PaymentModel::metadata($payment),
            'order'         => $order,
            'customer'      => $user,
            'items'         => model(OrderItemModel::class)->forOrder((int) $order['id']),
            'orderPayments' => model(PaymentModel::class)->forOrder((int) $order['id']),
            'webhookEvents' => model(WebhookEventModel::class)->forOrder((int) $order['id']),
        ]);
    }
}
