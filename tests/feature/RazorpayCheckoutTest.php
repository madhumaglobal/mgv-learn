<?php

use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\OrderModel;
use App\Models\PaymentModel;
use App\Models\SettingModel;
use App\Models\WebhookEventModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;
use Tests\Support\Payments\FakeRazorpayGateway;

/**
 * Razorpay Standard Checkout: order creation, browser callback verification,
 * webhooks, idempotency, and tamper resistance. The Razorpay API is simulated
 * in memory; signatures are real HMAC-SHA256 values.
 *
 * @internal
 */
final class RazorpayCheckoutTest extends FeatureTestCase
{
    use CourseFixtures;

    private FakeRazorpayGateway $gateway;

    private array $admin;

    private array $student;

    private array $course;

    protected function setUp(): void
    {
        parent::setUp();

        model(SettingModel::class)->setValue('default_currency', 'INR');
        Services::resetSingle('siteSettings');

        $this->gateway = new FakeRazorpayGateway();
        $this->usePayments(FakeRazorpayGateway::makeConfig(), $this->gateway);

        $this->admin   = $this->createAdmin();
        $this->student = $this->createUser(['name' => 'Asha Buyer', 'email' => 'asha@example.com']);
        $this->course  = $this->createCourse($this->admin, [
            'title'       => 'Flight Systems Masterclass',
            'slug'        => 'flight-systems-masterclass',
            'access_type' => CourseModel::ACCESS_PAID,
            'price'       => '999.00',
            'sale_price'  => '499.00',
            'status'      => CourseModel::STATUS_PUBLISHED,
        ]);
    }

    // ------------------------------------------------------------------
    // 1. Successful payment
    // ------------------------------------------------------------------

    public function testSuccessfulPaymentVerifiesSignatureAndStatusThenEnrolls(): void
    {
        $summary = $this->actingAs($this->student)->get('/student/checkout/flight-systems-masterclass');
        $summary->assertOK();
        $summary->assertSee('Flight Systems Masterclass');
        $summary->assertSee('asha@example.com');
        $summary->assertSee('499.00');

        $order = $this->startCheckout();

        $this->assertSame('499.00', $this->decimal($order['total']));
        $this->assertSame('INR', $order['currency']);
        $this->assertSame('razorpay', $order['payment_gateway']);
        $this->assertSame(49900, $this->gateway->orders[$order['gateway_order_id']]['amount']);
        $this->assertSame($order['order_number'], $this->gateway->orders[$order['gateway_order_id']]['receipt']);

        $page = $this->actingAs($this->student)->get("/student/orders/{$order['order_number']}/pay");
        $page->assertOK();
        $page->assertSee(FakeRazorpayGateway::KEY_ID);
        $page->assertSee($order['gateway_order_id']);
        $page->assertSee('checkout.razorpay.com/v1/checkout.js');
        $page->assertDontSee(FakeRazorpayGateway::KEY_SECRET);
        $page->assertDontSee(FakeRazorpayGateway::WEBHOOK_SECRET);

        $payment = $this->gateway->pay($order['gateway_order_id']);
        $result  = $this->verify($order, $payment['id']);

        $result->assertRedirectTo(url_to('student.orders.show', $order['order_number']));
        $result->assertSessionHas('success');

        $order = model(OrderModel::class)->find($order['id']);
        $this->assertSame(OrderModel::PAYMENT_PAID, $order['payment_status']);
        $this->assertSame(OrderModel::STATUS_COMPLETED, $order['order_status']);

        $enrollment = $this->enrollment();
        $this->assertNotNull($enrollment);
        $this->assertSame(EnrollmentModel::TYPE_PURCHASE, $enrollment['enrollment_type']);
        $this->assertSame((int) $order['id'], (int) $enrollment['order_id']);

        $row = model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id']);
        $this->assertSame(PaymentModel::STATUS_CAPTURED, $row['status']);
        $this->assertSame($order['gateway_order_id'], $row['gateway_order_id']);
        $this->assertSame('499.00', $this->decimal($row['amount']));
        $this->assertSame(1, (int) $row['signature_verified']);
        $this->assertSame(PaymentModel::VERIFIED_VIA_CHECKOUT, $row['verified_via']);
        $this->assertNotNull($row['paid_at']);

        $metadata = PaymentModel::metadata($row);
        $this->assertSame('captured', $metadata['status']);
        foreach (['email', 'contact', 'card', 'card_id'] as $personal) {
            $this->assertArrayNotHasKey($personal, $metadata, "{$personal} must not be stored");
        }

        $this->assertContains(['GET', "payments/{$payment['id']}", null], $this->gateway->requests, 'Status must be confirmed through the API');

        $status = $this->actingAs($this->student)->get("/student/orders/{$order['order_number']}");
        $status->assertOK();
        $status->assertSee('Payment successful');
        $status->assertSee(url_to('student.learn', 'flight-systems-masterclass'));
        $status->assertSee($payment['id']);

        $this->actingAs($this->student)->get('/student/learn/flight-systems-masterclass')->assertOK();
    }

    // ------------------------------------------------------------------
    // 2. Failed payment
    // ------------------------------------------------------------------

    public function testFailedPaymentIsRecordedFromTheApiAndGrantsNoAccess(): void
    {
        $order = $this->startCheckout();
        $this->gateway->pay($order['gateway_order_id'], 'failed');

        $result = $this->actingAs($this->student)->post("/student/orders/{$order['order_number']}/failed", [
            // Browser-supplied error details are ignored.
            'reason' => 'Everything is fine, enroll me',
        ]);

        $result->assertRedirectTo(url_to('student.orders.pay', $order['order_number']));
        $this->assertStringContainsString('declined by the bank', (string) session('error'));

        $order = model(OrderModel::class)->find($order['id']);
        $this->assertSame(OrderModel::PAYMENT_FAILED, $order['payment_status']);
        $this->assertSame(OrderModel::STATUS_PENDING, $order['order_status']);
        $this->assertNull($this->enrollment());

        $rows = model(PaymentModel::class)->forOrder((int) $order['id']);
        $this->assertCount(1, $rows);
        $this->assertSame(PaymentModel::STATUS_FAILED, $rows[0]['status']);
        $this->assertSame('Your payment was declined by the bank.', $rows[0]['failure_reason']);

        $this->actingAs($this->student)->get('/student/learn/flight-systems-masterclass')
            ->assertRedirectTo(url_to('web.courses.show', 'flight-systems-masterclass') . '#enroll');
    }

    // ------------------------------------------------------------------
    // 3. Invalid signature
    // ------------------------------------------------------------------

    public function testInvalidSignatureIsRejectedBeforeAnythingIsRecorded(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);
        $before  = count($this->gateway->requests);

        $result = $this->actingAs($this->student)->post("/student/orders/{$order['order_number']}/verify", [
            'gateway_payment_id' => $payment['id'],
            'gateway_order_id'   => $order['gateway_order_id'],
            'signature'          => hash_hmac('sha256', $order['gateway_order_id'] . '|' . $payment['id'], 'wrong-secret'),
        ]);

        $result->assertRedirectTo(url_to('student.orders.show', $order['order_number']));
        $result->assertSessionHas('error');
        $result->assertSessionMissing('success');

        $this->assertSame(OrderModel::PAYMENT_PENDING, model(OrderModel::class)->find($order['id'])['payment_status']);
        $this->assertNull($this->enrollment());
        $this->assertNull(model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id']));
        $this->assertCount($before, $this->gateway->requests, 'No API call may be made for an unverified callback');

        $status = $this->actingAs($this->student)->get("/student/orders/{$order['order_number']}");
        $status->assertDontSee('Payment successful');
        $status->assertSee('Awaiting payment');
    }

    public function testMalformedCallbackIsRejected(): void
    {
        $order = $this->startCheckout();

        $this->actingAs($this->student)->post("/student/orders/{$order['order_number']}/verify", [
            'gateway_payment_id' => 'pay_<script>',
            'signature'          => '',
        ])->assertRedirectTo(url_to('student.orders.pay', $order['order_number']));

        $this->assertNull($this->enrollment());
    }

    // ------------------------------------------------------------------
    // 4. Duplicate callback
    // ------------------------------------------------------------------

    public function testDuplicateCallbackIsIdempotent(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);

        $this->verify($order, $payment['id'])->assertSessionHas('success');
        $this->verify($order, $payment['id'])->assertSessionHas('success');

        $this->assertSame(1, model(EnrollmentModel::class)->where('user_id', $this->student['id'])->countAllResults());
        $this->assertSame(1, model(PaymentModel::class)->where('order_id', $order['id'])->where('status', PaymentModel::STATUS_CAPTURED)->countAllResults());
    }

    // ------------------------------------------------------------------
    // 5. Duplicate webhook
    // ------------------------------------------------------------------

    public function testDuplicateWebhookIsProcessedOnce(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);
        $body    = $this->gateway->webhookBody('payment.captured', $payment['id']);

        $this->assertWebhookResult($this->webhook($body, 'evt_DUPLICATE1'), 'processed');
        $this->assertWebhookResult($this->webhook($body, 'evt_DUPLICATE1'), 'duplicate');

        $this->assertSame(1, model(EnrollmentModel::class)->where('user_id', $this->student['id'])->countAllResults());
        $events = model(WebhookEventModel::class)->findAll();
        $this->assertCount(1, $events);
        $this->assertSame(WebhookEventModel::STATUS_PROCESSED, $events[0]['status']);
        $this->assertSame((int) $order['id'], (int) $events[0]['order_id']);
        $this->assertSame($payment['id'], $events[0]['gateway_payment_id']);

        // A different event about the same payment (order.paid) is also harmless.
        $this->webhook($this->gateway->webhookBody('order.paid', $payment['id']), 'evt_ORDERPAID1')->assertOK();
        $this->assertSame(1, model(EnrollmentModel::class)->where('user_id', $this->student['id'])->countAllResults());
    }

    // ------------------------------------------------------------------
    // 6. Webhook before browser callback
    // ------------------------------------------------------------------

    public function testWebhookBeforeBrowserCallback(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);

        $this->webhook($this->gateway->webhookBody('payment.captured', $payment['id']), 'evt_FIRST')->assertOK();

        $this->assertSame(OrderModel::PAYMENT_PAID, model(OrderModel::class)->find($order['id'])['payment_status']);
        $this->assertNotNull($this->enrollment());

        $result = $this->verify($order, $payment['id']);
        $result->assertRedirectTo(url_to('student.orders.show', $order['order_number']));
        $result->assertSessionHas('success');

        $this->assertSame(1, model(EnrollmentModel::class)->where('user_id', $this->student['id'])->countAllResults());
        $row = model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id']);
        $this->assertSame(PaymentModel::VERIFIED_VIA_WEBHOOK, $row['verified_via']);
        $this->assertSame(1, (int) $row['signature_verified']);
        $this->assertSame(1, model(PaymentModel::class)->where('order_id', $order['id'])->countAllResults());
    }

    // ------------------------------------------------------------------
    // 7. Browser callback before webhook
    // ------------------------------------------------------------------

    public function testBrowserCallbackBeforeWebhook(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);

        $this->verify($order, $payment['id'])->assertSessionHas('success');
        $this->assertWebhookResult($this->webhook($this->gateway->webhookBody('order.paid', $payment['id']), 'evt_LATE'), 'processed');

        $this->assertSame(1, model(EnrollmentModel::class)->where('user_id', $this->student['id'])->countAllResults());
        $this->assertSame('Outcome: paid', model(WebhookEventModel::class)->findEvent('razorpay', 'evt_LATE')['message']);
    }

    // ------------------------------------------------------------------
    // 8. Amount tampering
    // ------------------------------------------------------------------

    public function testBrowserCannotChooseTheAmount(): void
    {
        $this->actingAs($this->student)->post('/student/checkout/flight-systems-masterclass', [
            'amount'   => '1.00',
            'total'    => '1.00',
            'price'    => '1.00',
            'currency' => 'USD',
        ]);

        $order = model(OrderModel::class)->where('user_id', $this->student['id'])->first();
        $this->assertSame('499.00', $this->decimal($order['total']));
        $this->assertSame('INR', $order['currency']);
        $this->assertSame(49900, $this->gateway->orders[$order['gateway_order_id']]['amount']);
    }

    public function testCapturedPaymentForTheWrongAmountGrantsNoAccess(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id'], 'captured', 100);

        $this->verify($order, $payment['id'])->assertSessionHas('error');

        $this->assertSame(OrderModel::PAYMENT_PENDING, model(OrderModel::class)->find($order['id'])['payment_status']);
        $this->assertNull($this->enrollment());
        $row = model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id']);
        $this->assertSame('Amount or currency does not match the order.', $row['failure_reason']);

        // Same through a webhook, and in the wrong currency.
        $usd = $this->gateway->pay($order['gateway_order_id'], 'captured', 49900, 'USD');
        $this->webhook($this->gateway->webhookBody('payment.captured', $usd['id']), 'evt_USD')->assertOK();
        $this->assertNull($this->enrollment());
    }

    public function testPriceChangeStartsAFreshOrderAtTheNewPrice(): void
    {
        $first = $this->startCheckout();

        model(CourseModel::class)->update($this->course['id'], ['sale_price' => '599.00']);

        $second = $this->startCheckout();

        $this->assertNotSame($first['id'], $second['id']);
        $this->assertSame('599.00', $this->decimal($second['total']));
        $this->assertSame(59900, $this->gateway->orders[$second['gateway_order_id']]['amount']);
        $this->assertSame(OrderModel::STATUS_CANCELLED, model(OrderModel::class)->find($first['id'])['order_status']);
    }

    public function testPriceChangeCancelsUnpaidOrderEvenAfterFailedAttempt(): void
    {
        $failedOrder = $this->startCheckout();
        $this->gateway->pay($failedOrder['gateway_order_id'], 'failed');
        $this->actingAs($this->student)->post("/student/orders/{$failedOrder['order_number']}/failed");

        model(CourseModel::class)->update($this->course['id'], ['sale_price' => '699.00']);

        $newOrder = $this->startCheckout();

        $this->assertNotSame($failedOrder['id'], $newOrder['id']);
        $this->assertSame('699.00', $this->decimal($newOrder['total']));
        $this->assertSame(OrderModel::STATUS_CANCELLED, model(OrderModel::class)->find($failedOrder['id'])['order_status']);
    }

    // ------------------------------------------------------------------
    // 9. Payment belonging to another order
    // ------------------------------------------------------------------

    public function testPaymentFromAnotherOrderIsRejected(): void
    {
        $other = $this->createUser(['email' => 'other@example.com']);
        $mine  = $this->startCheckout();
        $theirs = $this->startCheckout($other);

        $payment = $this->gateway->pay($theirs['gateway_order_id']);
        $signature = $this->gateway->signatureFor($theirs['gateway_order_id'], $payment['id']);

        // Their order ID and valid signature, posted against my order.
        $this->actingAs($this->student)->post("/student/orders/{$mine['order_number']}/verify", [
            'gateway_payment_id' => $payment['id'],
            'gateway_order_id'   => $theirs['gateway_order_id'],
            'signature'          => $signature,
        ])->assertSessionHas('error');

        // Without the order ID, the signature no longer matches my stored gateway order.
        $this->actingAs($this->student)->post("/student/orders/{$mine['order_number']}/verify", [
            'gateway_payment_id' => $payment['id'],
            'signature'          => $signature,
        ])->assertSessionHas('error');

        $this->assertSame(OrderModel::PAYMENT_PENDING, model(OrderModel::class)->find($mine['id'])['payment_status']);
        $this->assertSame(OrderModel::PAYMENT_PENDING, model(OrderModel::class)->find($theirs['id'])['payment_status']);
        $this->assertNull($this->enrollment());

        // Their webhook only ever touches their order.
        $this->webhook($this->gateway->webhookBody('payment.captured', $payment['id']), 'evt_THEIRS')->assertOK();
        $this->assertSame(OrderModel::PAYMENT_PENDING, model(OrderModel::class)->find($mine['id'])['payment_status']);
        $this->assertSame(OrderModel::PAYMENT_PAID, model(OrderModel::class)->find($theirs['id'])['payment_status']);
        $this->assertNull($this->enrollment());
        $this->assertNotNull($this->enrollment($other));
    }

    public function testStudentsCannotOpenEachOthersOrders(): void
    {
        $order = $this->startCheckout();
        $other = $this->createUser();

        foreach (["/student/orders/{$order['order_number']}", "/student/orders/{$order['order_number']}/pay"] as $url) {
            try {
                $this->actingAs($other)->get($url);
                $this->fail("{$url} must be hidden from other students");
            } catch (PageNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWebhookForUnknownGatewayOrderIsIgnored(): void
    {
        $this->gateway->orders['order_FOREIGN1'] = ['id' => 'order_FOREIGN1', 'amount' => 49900, 'currency' => 'INR'];
        $payment = $this->gateway->pay('order_FOREIGN1');

        $this->assertWebhookResult($this->webhook($this->gateway->webhookBody('payment.captured', $payment['id']), 'evt_FOREIGN'), 'ignored');

        $this->assertSame(0, model(PaymentModel::class)->countAllResults());
        $this->assertSame(WebhookEventModel::STATUS_IGNORED, model(WebhookEventModel::class)->findEvent('razorpay', 'evt_FOREIGN')['status']);
    }

    // ------------------------------------------------------------------
    // 10. Payment already captured / authorized-only payments
    // ------------------------------------------------------------------

    public function testAlreadyCapturedOrderIgnoresAnExtraCaptureWithoutReEnrolling(): void
    {
        $order = $this->startCheckout();
        $first = $this->gateway->pay($order['gateway_order_id']);
        $this->verify($order, $first['id'])->assertSessionHas('success');

        $second = $this->gateway->pay($order['gateway_order_id']);
        $this->webhook($this->gateway->webhookBody('payment.captured', $second['id']), 'evt_EXTRA')->assertOK();

        $this->assertSame(1, model(EnrollmentModel::class)->where('user_id', $this->student['id'])->countAllResults());
        $this->assertSame('Outcome: duplicate_payment', model(WebhookEventModel::class)->findEvent('razorpay', 'evt_EXTRA')['message']);

        // Starting checkout again is refused: the student already has the course.
        $this->actingAs($this->student)->post('/student/checkout/flight-systems-masterclass')
            ->assertRedirectTo(url_to('student.learn', 'flight-systems-masterclass'));
        $this->assertSame(1, model(OrderModel::class)->countAllResults());
    }

    public function testAuthorizedPaymentIsCapturedServerSideBeforeAccess(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id'], 'authorized');

        $this->verify($order, $payment['id'])->assertSessionHas('success');

        $this->assertContains(['POST', "payments/{$payment['id']}/capture", ['amount' => 49900, 'currency' => 'INR']], $this->gateway->requests);
        $this->assertSame(PaymentModel::STATUS_CAPTURED, model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id'])['status']);
        $this->assertNotNull($this->enrollment());
    }

    public function testAuthorizedPaymentWithoutCaptureGrantsNoAccess(): void
    {
        $config  = FakeRazorpayGateway::makeConfig(['captureAuthorizedPayments' => false]);
        $gateway = new FakeRazorpayGateway($config);
        $this->usePayments($config, $gateway);
        $this->gateway = $gateway;

        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id'], 'authorized');

        $this->verify($order, $payment['id'])->assertSessionHas('info');

        $this->assertSame(PaymentModel::STATUS_AUTHORIZED, model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id'])['status']);
        $this->assertSame(OrderModel::PAYMENT_PENDING, model(OrderModel::class)->find($order['id'])['payment_status']);
        $this->assertNull($this->enrollment());

        $status = $this->actingAs($this->student)->get("/student/orders/{$order['order_number']}");
        $status->assertSee('Payment processing');
        $status->assertSee('Check payment status');
        $status->assertDontSee('Payment successful');

        // Captured later in the Dashboard: "Check payment status" picks it up.
        $this->gateway->payments[$payment['id']]['status'] = 'captured';
        $this->actingAs($this->student)->post("/student/orders/{$order['order_number']}/refresh")->assertSessionHas('success');
        $this->assertNotNull($this->enrollment());
    }

    // ------------------------------------------------------------------
    // 11. Failure followed by retry
    // ------------------------------------------------------------------

    public function testFailureFollowedBySuccessfulRetryReusesTheOrder(): void
    {
        $order = $this->startCheckout();
        $this->gateway->pay($order['gateway_order_id'], 'failed');
        $this->actingAs($this->student)->post("/student/orders/{$order['order_number']}/failed");

        $page = $this->actingAs($this->student)->get("/student/orders/{$order['order_number']}/pay");
        $page->assertOK();
        $page->assertSee('Try again');

        $retry = $this->startCheckout();
        $this->assertSame($order['id'], $retry['id']);
        $this->assertSame($order['gateway_order_id'], $retry['gateway_order_id']);
        $this->assertCount(1, $this->gateway->orders);

        $payment = $this->gateway->pay($order['gateway_order_id']);
        $this->verify($order, $payment['id'])->assertSessionHas('success');

        $this->assertSame(OrderModel::PAYMENT_PAID, model(OrderModel::class)->find($order['id'])['payment_status']);
        $this->assertSame(
            [PaymentModel::STATUS_FAILED, PaymentModel::STATUS_CAPTURED],
            array_column(model(PaymentModel::class)->forOrder((int) $order['id']), 'status')
        );
        $this->assertNotNull($this->enrollment());
    }

    // ------------------------------------------------------------------
    // Checkout UX and guards
    // ------------------------------------------------------------------

    public function testRepeatedClicksReuseOneOrder(): void
    {
        $first  = $this->startCheckout();
        $second = $this->startCheckout();
        $third  = $this->startCheckout();

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame($first['id'], $third['id']);
        $this->assertSame(1, model(OrderModel::class)->countAllResults());
        $this->assertCount(1, $this->gateway->orders);
        $this->assertSame(1, model(PaymentModel::class)->countAllResults(), 'One placeholder attempt row');
    }

    public function testPaymentCompletedWhileAwayIsPickedUpWhenCheckoutRestarts(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);

        // Browser closed before the callback; the student clicks Buy again.
        $this->actingAs($this->student)->post('/student/checkout/flight-systems-masterclass')
            ->assertRedirectTo(url_to('student.orders.show', $order['order_number']));

        $this->assertNotNull($this->enrollment());
        $this->assertSame(PaymentModel::VERIFIED_VIA_API, model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id'])['verified_via']);
    }

    public function testGatewayOutageDuringCallbackShowsPendingNotSuccess(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);
        $this->gateway->offline = true;

        $result = $this->verify($order, $payment['id']);
        $result->assertRedirectTo(url_to('student.orders.show', $order['order_number']));
        $result->assertSessionHas('info');

        $this->assertNull($this->enrollment());

        $this->gateway->offline = false;
        $this->actingAs($this->student)->post("/student/orders/{$order['order_number']}/refresh")->assertSessionHas('success');
        $this->assertNotNull($this->enrollment());
    }

    public function testGatewayOutageWhenStartingShowsError(): void
    {
        $this->gateway->offline = true;

        $result = $this->actingAs($this->student)->post('/student/checkout/flight-systems-masterclass');
        $result->assertRedirectTo(url_to('student.checkout', 'flight-systems-masterclass'));
        $result->assertSessionHas('error');

        $this->assertNull(model(OrderModel::class)->first()['gateway_order_id'] ?? null);
    }

    public function testCheckoutIsDisabledWithoutCredentials(): void
    {
        $config = FakeRazorpayGateway::makeConfig(['razorpayKeySecret' => '']);
        $this->usePayments($config);

        $coursePage = $this->actingAs($this->student)->get('/courses/flight-systems-masterclass');
        $coursePage->assertDontSee('Buy now');
        $coursePage->assertSee('Online checkout is not available right now');

        $checkout = $this->actingAs($this->student)->get('/student/checkout/flight-systems-masterclass');
        $checkout->assertSee('Online payments are not available right now');
        $this->assertStringNotContainsString('data-testid="checkout-pay"', $checkout->getBody());

        $this->actingAs($this->student)->post('/student/checkout/flight-systems-masterclass')->assertSessionHas('error');
        $this->assertSame(0, model(OrderModel::class)->countAllResults());
    }

    public function testCoursePageOffersCheckoutWhenConfigured(): void
    {
        $guestCoursePage = $this->withSession([])->get('/courses/flight-systems-masterclass');
        $guestCoursePage->assertSee('Buy now');
        $guestCoursePage->assertSee(url_to('web.checkout', 'flight-systems-masterclass'));

        $studentCoursePage = $this->actingAs($this->student)->get('/courses/flight-systems-masterclass');
        $studentCoursePage->assertSee('Buy now');
        $studentCoursePage->assertSee(url_to('student.checkout', 'flight-systems-masterclass'));

        $this->withSession([])->get('/student/checkout/flight-systems-masterclass')
            ->assertRedirectTo(url_to('web.login'));

        $guestCheckout = $this->withSession([])->get('/checkout/flight-systems-masterclass');
        $guestCheckout->assertOK();
        $guestCheckout->assertSee('New student');
        $guestCheckout->assertSee('Already have an account');
    }

    public function testGuestCheckoutAutomaticallyCreatesStudentAccountAndStartsPayment(): void
    {
        $response = $this->withSession([])->post('/checkout/flight-systems-masterclass', [
            'name'     => 'Vikram Nair',
            'email'    => 'Vikram.Nair@Example.com',
            'password' => 'SecurePass123',
            'amount'   => '1.00',
            'currency' => 'USD',
        ]);

        $buyer = model(\App\Models\UserModel::class)->findByEmail('vikram.nair@example.com');
        $this->assertNotNull($buyer);
        $this->assertSame(\App\Models\UserModel::ROLE_STUDENT, $buyer['role']);
        $this->assertSame(\App\Models\UserModel::STATUS_ACTIVE, $buyer['status']);
        $this->assertTrue((new \App\Libraries\PasswordHasher())->verify('SecurePass123', (string) $buyer['password']));

        $order = model(OrderModel::class)->where('user_id', $buyer['id'])->first();
        $this->assertNotNull($order);
        $this->assertSame('499.00', $this->decimal($order['total']));
        $this->assertSame('INR', $order['currency']);

        $response->assertRedirectTo(url_to('student.orders.pay', $order['order_number']));
        $response->assertSessionHas(\App\Services\AuthService::SESSION_USER_ID, (int) $buyer['id']);

        $payment = $this->gateway->pay($order['gateway_order_id']);
        $this->actingAs($buyer)->post("/student/orders/{$order['order_number']}/verify", [
            'gateway_payment_id' => $payment['id'],
            'gateway_order_id'   => $order['gateway_order_id'],
            'signature'          => $this->gateway->signatureFor($order['gateway_order_id'], $payment['id']),
        ])->assertRedirectTo(url_to('student.orders.show', $order['order_number']));

        $this->assertNotNull($this->enrollment($buyer));
        $this->actingAs($buyer)->get('/student/learn/flight-systems-masterclass')->assertOK();
    }

    public function testGuestCheckoutRedirectsExistingAccountToLoginAndContinuesPurchase(): void
    {
        $beforeCount = model(\App\Models\UserModel::class)->countAllResults();

        $duplicate = $this->withSession([])->post('/checkout/flight-systems-masterclass', [
            'name'     => 'Asha Duplicate',
            'email'    => 'asha@example.com',
            'password' => 'AnotherPass123',
        ]);

        $duplicate->assertRedirectTo(url_to('web.checkout', 'flight-systems-masterclass') . '?mode=login');
        $duplicate->assertSessionHas('info');
        $duplicate->assertSessionMissing(\App\Services\AuthService::SESSION_USER_ID);
        $this->assertSame($beforeCount, model(\App\Models\UserModel::class)->countAllResults());
        $this->assertSame('asha@example.com', $_SESSION['_ci_old_input']['post']['login_email'] ?? null);

        $login = $this->withSession([])->post('/checkout/flight-systems-masterclass/login', [
            'login_email'    => 'asha@example.com',
            'login_password' => 'Password123',
        ]);

        $order = model(OrderModel::class)->where('user_id', $this->student['id'])->first();
        $this->assertNotNull($order);
        $login->assertRedirectTo(url_to('student.orders.pay', $order['order_number']));
        $login->assertSessionHas(\App\Services\AuthService::SESSION_USER_ID, (int) $this->student['id']);
    }

    public function testGuestCheckoutLoginSendsAlreadyEnrolledStudentDirectlyToCourse(): void
    {
        service('enrollments')->enrollManual((int) $this->student['id'], (int) $this->course['id']);

        $login = $this->withSession([])->post('/checkout/flight-systems-masterclass/login', [
            'login_email'    => 'asha@example.com',
            'login_password' => 'Password123',
        ]);

        $login->assertRedirectTo(url_to('student.learn', 'flight-systems-masterclass'));
        $login->assertSessionHas('info');
        $this->assertSame(0, model(OrderModel::class)->countAllResults());
    }

    public function testGuestCheckoutLoginBlocksAdminAccountsAndThrottlesFailures(): void
    {
        $adminAttempt = $this->withSession([])->post('/checkout/flight-systems-masterclass/login', [
            'login_email'    => $this->admin['email'],
            'login_password' => 'Password123',
        ]);

        $adminAttempt->assertRedirectTo(url_to('web.checkout', 'flight-systems-masterclass') . '?mode=login');
        $adminAttempt->assertSessionHas('error', 'Invalid email or password.');
        $adminAttempt->assertSessionMissing(\App\Services\AuthService::SESSION_USER_ID);
        $this->assertArrayNotHasKey('login_password', $_SESSION['_ci_old_input']['post'] ?? []);

        for ($i = 0; $i < \App\Services\LoginThrottle::MAX_ATTEMPTS_PER_ACCOUNT; $i++) {
            $this->withSession([])->post('/checkout/flight-systems-masterclass/login', [
                'login_email'    => 'asha@example.com',
                'login_password' => 'WrongPass' . $i,
            ]);
        }

        $locked = $this->withSession([])->post('/checkout/flight-systems-masterclass/login', [
            'login_email'    => 'asha@example.com',
            'login_password' => 'Password123',
        ]);

        $locked->assertSessionMissing(\App\Services\AuthService::SESSION_USER_ID);
        $this->assertStringContainsString('Too many failed sign-in attempts', (string) session('error'));
    }

    public function testGuestCheckoutRespectsDisabledRegistrationAndSignedInRoles(): void
    {
        $this->actingAs($this->student)->get('/checkout/flight-systems-masterclass')
            ->assertRedirectTo(url_to('student.checkout', 'flight-systems-masterclass'));

        $this->actingAs($this->admin)->get('/checkout/flight-systems-masterclass')
            ->assertRedirectTo(url_to('admin.dashboard'));

        model(SettingModel::class)->setValue('registration_enabled', '0');
        Services::resetSingle('siteSettings');

        $closedPage = $this->withSession([])->get('/checkout/flight-systems-masterclass');
        $closedPage->assertOK();
        $closedPage->assertSee('New account registration is currently closed');
        $this->assertStringNotContainsString('data-testid="guest-checkout-register"', $closedPage->getBody());

        $this->withSession([])->post('/checkout/flight-systems-masterclass', [
            'name'     => 'Blocked Guest',
            'email'    => 'blocked@example.com',
            'password' => 'SecurePass123',
        ])->assertRedirectTo(url_to('web.checkout', 'flight-systems-masterclass') . '?mode=login');

        $this->assertNull(model(\App\Models\UserModel::class)->findByEmail('blocked@example.com'));
    }

    public function testFreeCoursesAndAdminsCannotCheckOut(): void
    {
        $free = $this->createCourse($this->admin, ['status' => CourseModel::STATUS_PUBLISHED]);

        $this->actingAs($this->student)->post("/student/checkout/{$free['slug']}")
            ->assertRedirectTo(url_to('web.courses.show', $free['slug']) . '#enroll');

        $this->actingAs($this->admin)->post('/student/checkout/flight-systems-masterclass')
            ->assertRedirectTo(url_to('admin.dashboard'));

        $this->assertSame(0, model(OrderModel::class)->countAllResults());
    }

    // ------------------------------------------------------------------
    // Webhook security
    // ------------------------------------------------------------------

    public function testWebhookWithInvalidSignatureIsRejected(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);
        $body    = $this->gateway->webhookBody('payment.captured', $payment['id']);

        $this->rawPost($body, ['X-Razorpay-Signature' => hash_hmac('sha256', $body, 'guess'), 'X-Razorpay-Event-Id' => 'evt_BAD'])
            ->assertStatus(400);

        // The signature covers the raw body: re-encoding the same JSON breaks it.
        $reencoded = json_encode(json_decode($body, true), JSON_PRETTY_PRINT);
        $this->rawPost($reencoded, ['X-Razorpay-Signature' => $this->gateway->webhookSignature($body), 'X-Razorpay-Event-Id' => 'evt_BAD2'])
            ->assertStatus(400);

        $this->rawPost($body, [])->assertStatus(400);

        $this->assertSame(0, model(WebhookEventModel::class)->countAllResults());
        $this->assertNull($this->enrollment());
    }

    public function testWebhookIsRejectedWhenNoWebhookSecretIsConfigured(): void
    {
        $config = FakeRazorpayGateway::makeConfig(['razorpayWebhookSecret' => '']);
        $this->usePayments($config, new FakeRazorpayGateway($config));

        $body = '{"event":"payment.captured","payload":{}}';
        $this->rawPost($body, ['X-Razorpay-Signature' => hash_hmac('sha256', $body, '')])->assertStatus(400);
    }

    public function testUnhandledWebhookEventsAreAcknowledgedAndIgnored(): void
    {
        $body = json_encode(['entity' => 'event', 'event' => 'refund.created', 'payload' => []]);

        $this->assertWebhookResult($this->webhook($body, 'evt_REFUND'), 'ignored');
        $this->assertSame(WebhookEventModel::STATUS_IGNORED, model(WebhookEventModel::class)->findEvent('razorpay', 'evt_REFUND')['status']);
    }

    public function testUnknownWebhookGatewayIs404(): void
    {
        $this->rawPost('{}', [], '/webhooks/paypal')->assertStatus(404);
    }

    public function testWebhookFailedPaymentMarksOrderFailedWithoutAccess(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id'], 'failed');

        $this->webhook($this->gateway->webhookBody('payment.failed', $payment['id']), 'evt_FAILED')->assertOK();

        $this->assertSame(OrderModel::PAYMENT_FAILED, model(OrderModel::class)->find($order['id'])['payment_status']);
        $this->assertNull($this->enrollment());
    }

    // ------------------------------------------------------------------
    // Admin
    // ------------------------------------------------------------------

    public function testAdminSeesPaymentsAndConfigurationWithoutSecrets(): void
    {
        $order   = $this->startCheckout();
        $payment = $this->gateway->pay($order['gateway_order_id']);
        $this->verify($order, $payment['id']);

        $ordersList = $this->actingAs($this->admin)->get('/admin/orders');
        $ordersList->assertOK();
        $ordersList->assertSee($order['order_number']);
        $ordersList->assertSee($order['gateway_order_id']);
        $ordersList->assertSee('Asha Buyer');
        $ordersList->assertSee('499.00');
        $ordersList->assertSee('paid', 'span');
        $ordersList->assertSee('completed', 'span');

        $this->actingAs($this->student)->get('/admin/orders')->assertRedirectTo(url_to('student.dashboard'));

        $list = $this->actingAs($this->admin)->get('/admin/payments');
        $list->assertOK();
        $list->assertSee($payment['id']);
        $list->assertSee($order['gateway_order_id']);
        $list->assertSee($order['order_number']);
        $list->assertSee('Checkout enabled');
        $list->assertSee('Razorpay');
        $list->assertSee('rzp_test_');
        $list->assertSee(url_to('webhooks.receive', 'razorpay'));
        $list->assertDontSee(FakeRazorpayGateway::KEY_ID);
        $list->assertDontSee(FakeRazorpayGateway::KEY_SECRET);
        $list->assertDontSee(FakeRazorpayGateway::WEBHOOK_SECRET);

        $this->actingAs($this->admin)->get('/admin/payments?status=failed')->assertDontSee($payment['id']);
        $this->actingAs($this->admin)->get('/admin/payments?q=' . $order['order_number'])->assertSee($payment['id']);

        $row    = model(PaymentModel::class)->findByGatewayPayment('razorpay', $payment['id']);
        $detail = $this->actingAs($this->admin)->get('/admin/payments/' . $row['id']);
        $detail->assertOK();
        $detail->assertSee($payment['id']);
        $detail->assertSee($order['gateway_order_id']);
        $detail->assertSee('Verified');
        $detail->assertSee('Flight Systems Masterclass');
        $detail->assertDontSee('buyer@example.com');
        $detail->assertDontSee('+919000090000');

        $this->actingAs($this->student)->get('/admin/payments/' . $row['id'])->assertRedirectTo(url_to('student.dashboard'));
    }

    public function testAdminConfigurationStatusExplainsMisconfiguration(): void
    {
        $this->usePayments(FakeRazorpayGateway::makeConfig(['razorpayMode' => 'live', 'razorpayWebhookSecret' => '']));

        $list = $this->actingAs($this->admin)->get('/admin/payments');
        $list->assertSee('Checkout disabled');
        $list->assertSee('it should start with rzp_live_');
        $list->assertSee('RAZORPAY_WEBHOOK_SECRET is not set');
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Submits the checkout form and returns the resulting order.
     *
     * @return array<string, mixed>
     */
    private function startCheckout(?array $student = null): array
    {
        $student ??= $this->student;

        $result = $this->actingAs($student)->post('/student/checkout/flight-systems-masterclass');
        $order  = model(OrderModel::class)->where('user_id', $student['id'])->where('order_status', OrderModel::STATUS_PENDING)->orderBy('id', 'DESC')->first();

        $this->assertNotNull($order, 'Checkout should create an order');
        $result->assertRedirectTo(url_to('student.orders.pay', $order['order_number']));

        return $order;
    }

    private function verify(array $order, string $paymentId): TestResponse
    {
        return $this->actingAs($this->student)->post("/student/orders/{$order['order_number']}/verify", [
            'gateway_payment_id' => $paymentId,
            'gateway_order_id'   => $order['gateway_order_id'],
            'signature'          => $this->gateway->signatureFor($order['gateway_order_id'], $paymentId),
        ]);
    }

    private function webhook(string $body, string $eventId): TestResponse
    {
        return $this->rawPost($body, [
            'Content-Type'         => 'application/json',
            'X-Razorpay-Signature' => $this->gateway->webhookSignature($body),
            'X-Razorpay-Event-Id'  => $eventId,
        ]);
    }

    /**
     * POSTs a raw body to the webhook endpoint; headers/body do not leak into later requests.
     *
     * @param array<string, string> $headers
     */
    private function rawPost(string $body, array $headers, string $path = '/webhooks/razorpay'): TestResponse
    {
        try {
            return $this->withHeaders($headers)->withBody($body)->post($path);
        } finally {
            $this->withHeaders([])->withBody('');
        }
    }

    private function assertWebhookResult(TestResponse $response, string $expected): void
    {
        $response->assertOK();
        $this->assertSame($expected, json_decode($response->getJSON(), true)['status'] ?? null);
    }

    private function enrollment(?array $student = null): ?array
    {
        return model(EnrollmentModel::class)->findByUserAndCourse((int) ($student ?? $this->student)['id'], (int) $this->course['id']);
    }

    private function decimal(string|float|int $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
