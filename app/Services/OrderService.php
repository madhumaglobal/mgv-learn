<?php

namespace App\Services;

use App\Exceptions\CheckoutException;
use App\Exceptions\PaymentVerificationException;
use App\Libraries\Payments\PaymentGatewayException;
use App\Libraries\Payments\PaymentGatewayInterface;
use App\Libraries\Payments\PaymentManager;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\PaymentModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Payments;
use RuntimeException;

/**
 * Orders and their payments.
 *
 * Rules enforced here:
 * - Amounts always come from the database price, never from the browser.
 * - An order is marked paid only when the gateway reports the payment as
 *   captured for exactly the order amount and currency.
 * - Completing an order and enrolling the student happen in one transaction,
 *   and are idempotent: browser callbacks, webhooks, and status checks can
 *   arrive in any order or more than once.
 * - A gateway payment is only ever applied to the internal order whose stored
 *   gateway order ID it carries.
 */
class OrderService
{
    /** The payment was captured and the order is paid (now or earlier). */
    public const OUTCOME_PAID = 'paid';

    /** Created or authorized, not captured yet. No access granted. */
    public const OUTCOME_PENDING = 'pending';

    public const OUTCOME_FAILED = 'failed';

    public const OUTCOME_REFUNDED = 'refunded';

    /** Captured, but the amount or currency differs from the order. No access granted. */
    public const OUTCOME_AMOUNT_MISMATCH = 'amount_mismatch';

    /** Captured, but the order had already been paid by a different payment. */
    public const OUTCOME_DUPLICATE_PAYMENT = 'duplicate_payment';

    /**
     * Payment status precedence: a later event never moves a payment backwards
     * (e.g. a delayed "authorized" after "captured").
     */
    private const STATUS_RANK = [
        PaymentModel::STATUS_CREATED    => 0,
        PaymentModel::STATUS_FAILED     => 1,
        PaymentModel::STATUS_AUTHORIZED => 2,
        PaymentModel::STATUS_CAPTURED   => 3,
        PaymentModel::STATUS_REFUNDED   => 4,
    ];

    private BaseConnection $db;
    private CourseModel $courses;
    private OrderModel $orders;
    private OrderItemModel $orderItems;
    private PaymentModel $payments;
    private EnrollmentModel $enrollmentRows;
    private UserModel $users;

    public function __construct(
        private readonly PaymentManager $gateways,
        private readonly EnrollmentService $enrollments,
        private readonly Payments $config,
        ?BaseConnection $db = null,
    ) {
        $this->db             = $db ?? Database::connect();
        $this->courses        = model(CourseModel::class);
        $this->orders         = model(OrderModel::class);
        $this->orderItems     = model(OrderItemModel::class);
        $this->payments       = model(PaymentModel::class);
        $this->enrollmentRows = model(EnrollmentModel::class);
        $this->users          = model(UserModel::class);
    }

    // ------------------------------------------------------------------
    // Orders
    // ------------------------------------------------------------------

    /**
     * Creates a pending order and its line items inside a database transaction.
     * Prices are read from the courses table.
     *
     * @param list<int> $courseIds
     *
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>}
     */
    public function createOrder(int $userId, array $courseIds, float $discount = 0.00, string $currency = 'USD'): array
    {
        $uniqueCourseIds = array_values(array_unique(array_map('intval', $courseIds)));

        if ($uniqueCourseIds === []) {
            throw new RuntimeException('At least one course is required to create an order.');
        }

        if ($discount < 0) {
            throw new RuntimeException('Discount cannot be negative.');
        }

        $this->db->transBegin();

        try {
            $subtotal    = 0.00;
            $itemsToSave = [];

            foreach ($uniqueCourseIds as $courseId) {
                $course = $this->courses->find($courseId);

                if ($course === null || $course['status'] !== CourseModel::STATUS_PUBLISHED) {
                    throw new RuntimeException("Course #{$courseId} is not available for purchase.");
                }

                if ($this->enrollmentRows->isEnrolled($userId, $courseId)) {
                    throw new RuntimeException("User is already enrolled in course #{$courseId}.");
                }

                $unitPrice = $this->courses->effectivePrice($course);
                $subtotal += $unitPrice;

                $itemsToSave[] = [
                    'course_id'    => $courseId,
                    'course_title' => $course['title'],
                    'price'        => self::decimal($unitPrice),
                ];
            }

            $appliedDiscount = min($discount, $subtotal);
            $total           = max(0.00, $subtotal - $appliedDiscount);

            $orderId = $this->orders->insert([
                'order_number'   => $this->orders->generateOrderNumber(),
                'user_id'        => $userId,
                'subtotal'       => self::decimal($subtotal),
                'discount'       => self::decimal($appliedDiscount),
                'total'          => self::decimal($total),
                'currency'       => strtoupper($currency),
                'payment_status' => OrderModel::PAYMENT_PENDING,
                'order_status'   => OrderModel::STATUS_PENDING,
            ], true);

            if ($orderId === false) {
                throw new RuntimeException('Failed to create order: ' . implode(' ', $this->orders->errors()));
            }

            foreach ($itemsToSave as $item) {
                if ($this->orderItems->insert(['order_id' => $orderId] + $item) === false) {
                    throw new RuntimeException('Failed to create order item.');
                }
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Database transaction failed while creating order.');
            }

            $this->db->transCommit();

            return [
                'order' => $this->orders->find($orderId),
                'items' => $this->orderItems->forOrder((int) $orderId),
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Starts or resumes checkout for one paid course: reuses the student's open
     * order for the course when the price is unchanged (so repeated clicks never
     * create duplicates), then makes sure it has a gateway order.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $course
     *
     * @return array{order: array<string, mixed>, reused: bool}
     *
     * @throws CheckoutException
     * @throws PaymentGatewayException When the gateway order cannot be created
     */
    public function startCheckout(array $user, array $course, string $currency): array
    {
        $gateway  = $this->gateway();
        $userId   = (int) $user['id'];
        $courseId = (int) $course['id'];
        $currency = strtoupper($currency);

        if (($user['role'] ?? null) !== UserModel::ROLE_STUDENT) {
            throw new CheckoutException('Only student accounts can buy courses.');
        }

        if ($course['status'] !== CourseModel::STATUS_PUBLISHED || $course['access_type'] !== CourseModel::ACCESS_PAID) {
            throw new CheckoutException('This course is not available for purchase.');
        }

        $price = $this->courses->effectivePrice($course);

        if ($price <= 0 || $gateway->toMinorUnits($price, $currency) <= 0) {
            throw new CheckoutException('This course does not have a valid price yet.');
        }

        $enrollment = $this->enrollmentRows->findByUserAndCourse($userId, $courseId);

        if ($enrollment !== null) {
            throw new CheckoutException(EnrollmentModel::grantsAccess($enrollment)
                ? 'You are already enrolled in this course.'
                : 'Your access to this course is suspended. Please contact us.');
        }

        if (! $gateway->isConfigured()) {
            throw new CheckoutException('Online payments are not available right now. Please try again later.');
        }

        [$order, $reused] = $this->findOrCreateOpenOrder($userId, $course, $price, $currency, $gateway->name());

        if (! empty($order['gateway_order_id'])) {
            // Pick up any payment that completed while the student was away.
            try {
                $order = $this->syncOrder($order)['order'];
            } catch (PaymentGatewayException $e) {
                log_message('warning', 'Could not sync order {order} before resuming checkout: {message}', [
                    'order' => $order['order_number'], 'message' => $e->getMessage(),
                ]);
            }

            return ['order' => $order, 'reused' => $reused];
        }

        return ['order' => $this->attachGatewayOrder($order, $gateway, $courseId), 'reused' => $reused];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function orderForUser(string $orderNumber, int $userId): ?array
    {
        if (preg_match('/^PKH-\d{8}-[A-F0-9]{8}$/', $orderNumber) !== 1) {
            return null;
        }

        return $this->orders->findForUser($orderNumber, $userId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function items(int $orderId): array
    {
        return $this->orderItems->forOrder($orderId);
    }

    /**
     * The course behind a single-course order, if it still exists.
     *
     * @param array<string, mixed> $order
     *
     * @return array<string, mixed>|null
     */
    public function courseFor(array $order): ?array
    {
        $items = $this->items((int) $order['id']);

        return $items === [] ? null : $this->courses->find((int) $items[0]['course_id']);
    }

    /**
     * The most recent failure message for an unpaid order, for the retry screen.
     *
     * @param array<string, mixed> $order
     */
    public function lastFailureReason(array $order): ?string
    {
        $row = $this->payments->where('order_id', (int) $order['id'])
            ->where('status', PaymentModel::STATUS_FAILED)
            ->orderBy('id', 'DESC')
            ->first();

        return $row['failure_reason'] ?? null;
    }

    // ------------------------------------------------------------------
    // Payment confirmation
    // ------------------------------------------------------------------

    /**
     * Handles the Checkout success callback: verifies the signature against the
     * stored gateway order ID, then confirms the payment status with the
     * gateway API before recording anything.
     *
     * @param array<string, mixed> $order
     *
     * @return array{outcome: string, order: array<string, mixed>, payment: array<string, mixed>}
     *
     * @throws PaymentVerificationException
     * @throws PaymentGatewayException When the gateway API cannot be reached
     */
    public function confirmCheckoutPayment(array $order, string $postedGatewayOrderId, string $gatewayPaymentId, string $signature): array
    {
        $gateway        = $this->gatewayFor($order);
        $gatewayOrderId = (string) ($order['gateway_order_id'] ?? '');

        if ($gatewayOrderId === '') {
            throw new PaymentVerificationException('This order has no payment in progress.');
        }

        if ($postedGatewayOrderId !== '' && ! hash_equals($gatewayOrderId, $postedGatewayOrderId)) {
            log_message('warning', 'Checkout callback for order {order} carried a different gateway order ID.', ['order' => $order['order_number']]);

            throw new PaymentVerificationException('This payment does not belong to this order.');
        }

        if (! $gateway->verifyPaymentSignature($gatewayOrderId, $gatewayPaymentId, $signature)) {
            log_message('warning', 'Invalid payment signature for order {order}.', ['order' => $order['order_number']]);

            throw new PaymentVerificationException('We could not verify this payment. If money was deducted, it will be confirmed automatically or refunded by the bank.');
        }

        $payment = $this->captureIfAuthorized($order, $gateway->fetchPayment($gatewayPaymentId), $gateway);

        return $this->applyGatewayPayment($order, $payment, PaymentModel::VERIFIED_VIA_CHECKOUT, true);
    }

    /**
     * Reconciles an order with the gateway API (every payment attempt on its
     * gateway order). Used by "Check payment status", after a failed attempt,
     * and before resuming checkout.
     *
     * @param array<string, mixed> $order
     *
     * @return array{outcome: string, order: array<string, mixed>}
     *
     * @throws PaymentGatewayException
     */
    public function syncOrder(array $order): array
    {
        if (empty($order['gateway_order_id'])) {
            return ['outcome' => self::orderOutcome($order), 'order' => $order];
        }

        $gateway  = $this->gatewayFor($order);
        $attempts = $gateway->fetchOrderPayments((string) $order['gateway_order_id']);

        usort($attempts, static fn (array $a, array $b): int => ((int) ($a['metadata']['created_at'] ?? 0)) <=> ((int) ($b['metadata']['created_at'] ?? 0)));

        foreach ($attempts as $payment) {
            try {
                $this->applyGatewayPayment($order, $this->captureIfAuthorized($order, $payment, $gateway), PaymentModel::VERIFIED_VIA_API, false);
            } catch (PaymentVerificationException $e) {
                log_message('error', 'Skipped payment {payment} while syncing order {order}: {message}', [
                    'payment' => $payment['id'], 'order' => $order['order_number'], 'message' => $e->getMessage(),
                ]);
            }
        }

        $fresh = $this->orders->find((int) $order['id']);

        return ['outcome' => self::orderOutcome($fresh), 'order' => $fresh];
    }

    /**
     * Applies a payment from a signature-verified webhook to the internal order
     * that owns its gateway order ID.
     *
     * @param array<string, mixed> $payment Normalized payment
     *
     * @return array{outcome: string, order: array<string, mixed>|null, payment?: array<string, mixed>}
     */
    public function applyWebhookPayment(string $gatewayName, array $payment): array
    {
        $gatewayOrderId = (string) ($payment['order_id'] ?? '');
        $order          = $gatewayOrderId === '' ? null : $this->orders->findByGatewayOrder($gatewayName, $gatewayOrderId);

        if ($order === null) {
            return ['outcome' => 'unknown_order', 'order' => null];
        }

        return $this->applyGatewayPayment($order, $payment, PaymentModel::VERIFIED_VIA_WEBHOOK, true);
    }

    /**
     * Records a gateway payment against its internal order and completes the
     * order when — and only when — the payment is captured for the exact order
     * amount. Safe to call repeatedly with the same payment.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $payment Normalized payment from the gateway
     *
     * @return array{outcome: string, order: array<string, mixed>, payment: array<string, mixed>}
     *
     * @throws PaymentVerificationException When the payment belongs to a different order
     */
    public function applyGatewayPayment(array $order, array $payment, string $source, bool $signatureVerified): array
    {
        $this->db->transBegin();

        try {
            $this->lockRow('orders', (int) $order['id']);
            $order = $this->orders->find((int) $order['id']) ?? throw new RuntimeException('Order not found.');

            $gateway        = $this->gatewayFor($order);
            $gatewayName    = $gateway->name();
            $gatewayOrderId = (string) ($order['gateway_order_id'] ?? '');
            $paymentId      = (string) ($payment['id'] ?? '');

            if ($paymentId === '' || $gatewayOrderId === '' || ($payment['order_id'] ?? null) !== $gatewayOrderId) {
                throw new PaymentVerificationException('This payment does not belong to this order.');
            }

            $row = $this->payments->findByGatewayPayment($gatewayName, $paymentId);

            if ($row !== null && (int) $row['order_id'] !== (int) $order['id']) {
                throw new PaymentVerificationException('This payment is already recorded against a different order.');
            }

            $row ??= $this->payments->findOpenAttempt((int) $order['id'], $gatewayName, $gatewayOrderId);

            $currency      = $payment['currency'] !== '' ? (string) $payment['currency'] : (string) $order['currency'];
            $amountMatches = (int) $payment['amount'] === $gateway->toMinorUnits((string) $order['total'], (string) $order['currency'])
                && $currency === strtoupper((string) $order['currency']);
            $status        = self::mergeStatus($row['status'] ?? null, (string) $payment['status']);
            $isSettled     = in_array($status, [PaymentModel::STATUS_CAPTURED, PaymentModel::STATUS_REFUNDED], true);

            $failureReason = match (true) {
                $status === PaymentModel::STATUS_FAILED => mb_substr((string) ($payment['error_description'] ?? $payment['error_code'] ?? 'The payment failed.'), 0, 255),
                $isSettled && ! $amountMatches          => 'Amount or currency does not match the order.',
                default                                 => null,
            };

            $data = [
                'order_id'           => (int) $order['id'],
                'payment_gateway'    => $gatewayName,
                'gateway_order_id'   => $gatewayOrderId,
                'transaction_id'     => $paymentId,
                'amount'             => $gateway->fromMinorUnits((int) $payment['amount'], $currency),
                'currency'           => $currency,
                'status'             => $status,
                'signature_verified' => ($signatureVerified || (int) ($row['signature_verified'] ?? 0) === 1) ? 1 : 0,
                'verified_via'       => $row['verified_via'] ?? $source,
                'failure_reason'     => $failureReason,
                'payment_response'   => PaymentModel::sanitizeResponse((array) ($payment['metadata'] ?? [])),
                'paid_at'            => $isSettled ? ($row['paid_at'] ?? gmdate('Y-m-d H:i:s')) : null,
            ];

            if ($row === null) {
                $rowId = $this->payments->insert($data, true);
            } else {
                $rowId = (int) $row['id'];

                if (! $this->payments->update($rowId, $data)) {
                    $rowId = false;
                }
            }

            if ($rowId === false) {
                throw new RuntimeException('Failed to record payment: ' . implode(' ', $this->payments->errors()));
            }

            $outcome = $this->settleOrder($order, (int) $rowId, $status, $amountMatches, $paymentId);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Database transaction failed while recording payment.');
            }

            $this->db->transCommit();

            return [
                'outcome' => $outcome,
                'order'   => $this->orders->find((int) $order['id']),
                'payment' => $this->payments->find((int) $rowId),
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Order-level status for screens: paid, failed (retry possible), or pending.
     *
     * @param array<string, mixed> $order
     */
    public static function orderOutcome(array $order): string
    {
        return match ($order['payment_status']) {
            OrderModel::PAYMENT_PAID     => self::OUTCOME_PAID,
            OrderModel::PAYMENT_FAILED   => self::OUTCOME_FAILED,
            OrderModel::PAYMENT_REFUNDED => self::OUTCOME_REFUNDED,
            default                      => self::OUTCOME_PENDING,
        };
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Decides what a recorded payment means for its order. Runs inside the
     * applyGatewayPayment() transaction with the order row locked.
     *
     * @param array<string, mixed> $order
     */
    private function settleOrder(array $order, int $paymentRowId, string $status, bool $amountMatches, string $paymentId): string
    {
        $orderPaid = $order['payment_status'] === OrderModel::PAYMENT_PAID;

        if ($status === PaymentModel::STATUS_REFUNDED) {
            return self::OUTCOME_REFUNDED;
        }

        if ($status === PaymentModel::STATUS_FAILED) {
            if (! $orderPaid && $order['payment_status'] !== OrderModel::PAYMENT_FAILED) {
                $this->updateOrder($order, ['payment_status' => OrderModel::PAYMENT_FAILED]);
            }

            return self::OUTCOME_FAILED;
        }

        if ($status !== PaymentModel::STATUS_CAPTURED) {
            return self::OUTCOME_PENDING;
        }

        if (! $amountMatches) {
            log_message('critical', 'Captured payment {payment} does not match the amount/currency of order {order}; access not granted.', [
                'payment' => $paymentId, 'order' => $order['order_number'],
            ]);

            return self::OUTCOME_AMOUNT_MISMATCH;
        }

        if ($orderPaid) {
            $otherCaptured = $this->payments->where('order_id', (int) $order['id'])
                ->where('id !=', $paymentRowId)
                ->where('status', PaymentModel::STATUS_CAPTURED)
                ->countAllResults();

            if ($otherCaptured > 0) {
                log_message('warning', 'Order {order} was already paid; payment {payment} is an extra capture and may need a refund.', [
                    'order' => $order['order_number'], 'payment' => $paymentId,
                ]);

                return self::OUTCOME_DUPLICATE_PAYMENT;
            }

            return self::OUTCOME_PAID;
        }

        $this->updateOrder($order, [
            'payment_status' => OrderModel::PAYMENT_PAID,
            'order_status'   => OrderModel::STATUS_COMPLETED,
        ]);

        $this->enrollments->enrollPaidOrder($order, $this->orderItems->forOrder((int) $order['id']));

        \CodeIgniter\Events\Events::trigger('mgv.order.paid', $this->orders->find((int) $order['id']) ?? $order);

        return self::OUTCOME_PAID;
    }

    /**
     * Captures an authorized payment server-side for the exact order amount,
     * when enabled. Anything that does not match the order is left untouched.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $payment
     *
     * @return array<string, mixed>
     */
    private function captureIfAuthorized(array $order, array $payment, PaymentGatewayInterface $gateway): array
    {
        $expected = $gateway->toMinorUnits((string) $order['total'], (string) $order['currency']);

        if (! $this->config->captureAuthorizedPayments
            || $payment['status'] !== PaymentModel::STATUS_AUTHORIZED
            || ($payment['order_id'] ?? null) !== $order['gateway_order_id']
            || (int) $payment['amount'] !== $expected
            || $payment['currency'] !== strtoupper((string) $order['currency'])) {
            return $payment;
        }

        try {
            return $gateway->capturePayment((string) $payment['id'], $expected, (string) $order['currency']);
        } catch (PaymentGatewayException $e) {
            // Usually a concurrent capture (webhook/auto-capture); re-read the real state.
            log_message('warning', 'Capturing payment {payment} failed: {message}', ['payment' => $payment['id'], 'message' => $e->getMessage()]);

            return $gateway->fetchPayment((string) $payment['id']);
        }
    }

    /**
     * @param array<string, mixed> $course
     *
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function findOrCreateOpenOrder(int $userId, array $course, float $price, string $currency, string $gatewayName): array
    {
        $this->db->transBegin();

        try {
            // Serialises checkout starts per student (MySQL); SQLite locks the whole database on write.
            $this->lockRow('users', $userId);

            $reusable = null;

            foreach ($this->orders->openOrdersForCourse($userId, (int) $course['id']) as $open) {
                $matches = abs((float) $open['total'] - $price) < 0.001
                    && strtoupper((string) $open['currency']) === $currency
                    && in_array($open['payment_gateway'], [null, '', $gatewayName], true);

                if ($matches && $reusable === null) {
                    $reusable = $open;

                    continue;
                }

                if (! $matches && ! $this->hasProtectedPaymentAttempt((int) $open['id'])) {
                    // Stale price and no authorized/captured payment: retire it so it is never reused.
                    $this->updateOrder($open, ['order_status' => OrderModel::STATUS_CANCELLED]);
                }
            }

            if ($reusable === null) {
                $reusable = $this->createOrder($userId, [(int) $course['id']], 0.00, $currency)['order'];
                $reused   = false;
            } else {
                $reused = true;
            }

            $this->db->transCommit();

            return [$reusable, $reused];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Creates the gateway order and stores its ID on the internal order. If a
     * concurrent request attached one first, that one is kept.
     *
     * @param array<string, mixed> $order
     *
     * @return array<string, mixed>
     */
    private function attachGatewayOrder(array $order, PaymentGatewayInterface $gateway, int $courseId): array
    {
        $amount = $gateway->toMinorUnits((string) $order['total'], (string) $order['currency']);

        $gatewayOrder = $gateway->createOrder($amount, (string) $order['currency'], (string) $order['order_number'], [
            'order_number' => (string) $order['order_number'],
            'course_id'    => (string) $courseId,
        ]);

        $this->db->transBegin();

        try {
            $attached = $this->db->table('orders')
                ->set(['payment_gateway' => $gateway->name(), 'gateway_order_id' => $gatewayOrder['id'], 'updated_at' => gmdate('Y-m-d H:i:s')])
                ->where('id', (int) $order['id'])
                ->where('gateway_order_id', null)
                ->update();

            if ($attached && $this->db->affectedRows() === 1) {
                $inserted = $this->payments->insert([
                    'order_id'         => (int) $order['id'],
                    'payment_gateway'  => $gateway->name(),
                    'gateway_order_id' => $gatewayOrder['id'],
                    'transaction_id'   => null,
                    'amount'           => (string) $order['total'],
                    'currency'         => (string) $order['currency'],
                    'status'           => PaymentModel::STATUS_CREATED,
                ]);

                if ($inserted === false) {
                    throw new RuntimeException('Failed to record payment attempt: ' . implode(' ', $this->payments->errors()));
                }
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return $this->orders->find((int) $order['id']);
    }

    private function hasProtectedPaymentAttempt(int $orderId): bool
    {
        return $this->payments->where('order_id', $orderId)
            ->whereIn('status', [
                PaymentModel::STATUS_AUTHORIZED,
                PaymentModel::STATUS_CAPTURED,
                PaymentModel::STATUS_REFUNDED,
            ])
            ->countAllResults() > 0;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $changes
     */
    private function updateOrder(array $order, array $changes): void
    {
        $ok = $this->orders->update((int) $order['id'], ['id' => (int) $order['id'], 'order_number' => $order['order_number']] + $changes);

        if (! $ok) {
            throw new RuntimeException('Failed to update order: ' . implode(' ', $this->orders->errors()));
        }
    }

    private function lockRow(string $table, int $id): void
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $this->db->query('SELECT id FROM ' . $this->db->protectIdentifiers($table, true) . ' WHERE id = ? FOR UPDATE', [$id]);
        }
    }

    private function gateway(): PaymentGatewayInterface
    {
        return $this->gateways->default();
    }

    /**
     * @param array<string, mixed> $order
     */
    private function gatewayFor(array $order): PaymentGatewayInterface
    {
        $name = (string) ($order['payment_gateway'] ?? '');

        return $name !== '' ? $this->gateways->gateway($name) : $this->gateway();
    }

    private static function mergeStatus(?string $current, string $incoming): string
    {
        if ($current === null || ! isset(self::STATUS_RANK[$current])) {
            return $incoming;
        }

        return (self::STATUS_RANK[$incoming] ?? 0) >= self::STATUS_RANK[$current] ? $incoming : $current;
    }

    private static function decimal(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
