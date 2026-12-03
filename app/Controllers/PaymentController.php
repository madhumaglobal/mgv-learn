<?php

namespace App\Controllers;

use App\Exceptions\PaymentVerificationException;
use App\Libraries\Payments\PaymentGatewayException;
use App\Models\OrderModel;
use App\Models\PaymentModel;
use App\Services\OrderService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Student-side payment results. Success is only ever shown for orders the
 * server has marked paid after verifying the payment with the gateway.
 */
class PaymentController extends BaseController
{
    /**
     * Checkout success callback: payment ID, gateway order ID, and signature
     * from the browser. Verified on the server before anything is recorded.
     */
    public function verify(string $orderNumber): RedirectResponse
    {
        $order = $this->findOrder($orderNumber);

        $rules = [
            'gateway_payment_id' => 'required|max_length[100]|regex_match[/^[A-Za-z0-9_]+$/]',
            'gateway_order_id'   => 'permit_empty|max_length[100]|regex_match[/^[A-Za-z0-9_]+$/]',
            'signature'          => 'required|max_length[200]|regex_match[/^[A-Za-z0-9]+$/]',
        ];

        if (! $this->validateData((array) $this->request->getPost(array_keys($rules)), $rules)) {
            return redirect()->to(url_to('student.orders.pay', $order['order_number']))
                ->with('error', 'The payment response was incomplete. If money was deducted, use “Check payment status” on your order page.');
        }

        $input = $this->validator->getValidated();

        try {
            $result = $this->orders()->confirmCheckoutPayment(
                $order,
                (string) ($input['gateway_order_id'] ?? ''),
                (string) $input['gateway_payment_id'],
                (string) $input['signature']
            );
        } catch (PaymentVerificationException $e) {
            return redirect()->to(url_to('student.orders.show', $order['order_number']))->with('error', $e->getMessage());
        } catch (PaymentGatewayException $e) {
            log_message('error', 'Confirming payment for order {order} failed: {message}', ['order' => $order['order_number'], 'message' => $e->getMessage()]);

            return redirect()->to(url_to('student.orders.show', $order['order_number']))
                ->with('info', 'We received your payment details and are still confirming them. Check again in a minute.');
        }

        return $this->redirectForOutcome($result['outcome'], $result['order']);
    }

    /**
     * Called after a failed attempt in the checkout window. The browser's error
     * details are not trusted; the order is re-read from the gateway API.
     */
    public function failed(string $orderNumber): RedirectResponse
    {
        $order = $this->findOrder($orderNumber);

        try {
            $order = $this->orders()->syncOrder($order)['order'];
        } catch (PaymentGatewayException $e) {
            log_message('error', 'Syncing order {order} after a failed attempt failed: {message}', ['order' => $order['order_number'], 'message' => $e->getMessage()]);
        }

        if ($order['payment_status'] === OrderModel::PAYMENT_PAID) {
            return redirect()->to(url_to('student.orders.show', $order['order_number']));
        }

        $reason = $this->orders()->lastFailureReason($order);

        return redirect()->to(url_to('student.orders.pay', $order['order_number']))
            ->with('error', 'Your payment was not completed' . ($reason !== null ? ': ' . rtrim($reason, '.') . '.' : '.') . ' No access was granted. You can try again.');
    }

    /**
     * "Check payment status": asks the gateway for the latest state of the order.
     */
    public function refresh(string $orderNumber): RedirectResponse
    {
        $order = $this->findOrder($orderNumber);

        if ($order['payment_status'] === OrderModel::PAYMENT_PAID) {
            return redirect()->to(url_to('student.orders.show', $order['order_number']));
        }

        try {
            $result = $this->orders()->syncOrder($order);
        } catch (PaymentGatewayException $e) {
            log_message('error', 'Refreshing order {order} failed: {message}', ['order' => $order['order_number'], 'message' => $e->getMessage()]);

            return redirect()->to(url_to('student.orders.show', $order['order_number']))
                ->with('error', 'We could not reach the payment provider. Please try again in a moment.');
        }

        return $this->redirectForOutcome($result['outcome'], $result['order']);
    }

    /**
     * Order result page: confirmation with course access, or the current
     * pending/failed state with retry options.
     */
    public function show(string $orderNumber): string
    {
        $order    = $this->findOrder($orderNumber);
        $payments = model(PaymentModel::class)->forOrder((int) $order['id']);
        $captured = array_values(array_filter($payments, static fn (array $p): bool => $p['status'] === PaymentModel::STATUS_CAPTURED));

        return $this->render('checkout/status', [
            'pageTitle'     => 'Order ' . $order['order_number'],
            'activeNav'     => 'catalog',
            'order'         => $order,
            'items'         => $this->orders()->items((int) $order['id']),
            'course'        => $this->orders()->courseFor($order),
            'outcome'       => OrderService::orderOutcome($order),
            'payment'       => $captured[0] ?? null,
            'hasAttempts'   => array_filter($payments, static fn (array $p): bool => $p['transaction_id'] !== null) !== [],
            'authorized'    => array_filter($payments, static fn (array $p): bool => $p['status'] === PaymentModel::STATUS_AUTHORIZED) !== [],
            'failureReason' => $order['payment_status'] === OrderModel::PAYMENT_FAILED ? $this->orders()->lastFailureReason($order) : null,
        ]);
    }

    /**
     * @param array<string, mixed> $order
     */
    private function redirectForOutcome(string $outcome, array $order): RedirectResponse
    {
        $statusUrl = url_to('student.orders.show', $order['order_number']);

        return match ($outcome) {
            OrderService::OUTCOME_PAID => redirect()->to($statusUrl)->with('success', 'Payment confirmed. You now have full access to the course.'),
            OrderService::OUTCOME_FAILED => redirect()->to(url_to('student.orders.pay', $order['order_number']))
                ->with('error', 'Your payment was not completed. No access was granted. You can try again.'),
            OrderService::OUTCOME_AMOUNT_MISMATCH, OrderService::OUTCOME_DUPLICATE_PAYMENT => redirect()->to($statusUrl)
                ->with('error', 'We received a payment we could not match to this order automatically. Please contact us with your order number.'),
            default => redirect()->to($statusUrl)->with('info', 'Your payment is not confirmed yet. Access unlocks as soon as it is captured.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function findOrder(string $orderNumber): array
    {
        return $this->orders()->orderForUser($orderNumber, (int) $this->auth->id()) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function orders(): OrderService
    {
        return service('orders');
    }
}
