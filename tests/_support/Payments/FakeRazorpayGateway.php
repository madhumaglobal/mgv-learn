<?php

namespace Tests\Support\Payments;

use App\Libraries\Payments\PaymentGatewayException;
use App\Libraries\Payments\RazorpayGateway;
use Config\Payments;

/**
 * RazorpayGateway with the HTTP layer replaced by an in-memory Razorpay API
 * (orders, payments, capture). Signature and webhook verification run through
 * the real implementation with test secrets.
 */
final class FakeRazorpayGateway extends RazorpayGateway
{
    public const KEY_ID         = 'rzp_test_FakeKey12345';
    public const KEY_SECRET     = 'fake_key_secret_never_shown';
    public const WEBHOOK_SECRET = 'fake_webhook_secret_never_shown';

    /** @var array<string, array<string, mixed>> */
    public array $orders = [];

    /** @var array<string, array<string, mixed>> */
    public array $payments = [];

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>|null}> */
    public array $requests = [];

    public bool $offline = false;

    public function __construct(?Payments $config = null)
    {
        parent::__construct($config ?? self::makeConfig());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function makeConfig(array $overrides = []): Payments
    {
        $config                        = new Payments();
        $config->razorpayKeyId         = self::KEY_ID;
        $config->razorpayKeySecret     = self::KEY_SECRET;
        $config->razorpayWebhookSecret = self::WEBHOOK_SECRET;
        $config->razorpayMode          = 'test';

        foreach ($overrides as $property => $value) {
            $config->{$property} = $value;
        }

        return $config;
    }

    /**
     * A customer completes (or fails) a payment in Checkout.
     *
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed> The Razorpay payment entity
     */
    public function pay(string $orderId, string $status = 'captured', ?int $amount = null, ?string $currency = null, array $extra = []): array
    {
        $order = $this->orders[$orderId] ?? throw new \LogicException("Unknown fake order {$orderId}");
        $id    = 'pay_' . strtoupper(bin2hex(random_bytes(7)));

        $this->payments[$id] = array_merge([
            'id'                => $id,
            'entity'            => 'payment',
            'amount'            => $amount ?? $order['amount'],
            'currency'          => $currency ?? $order['currency'],
            'status'            => $status,
            'order_id'          => $orderId,
            'method'            => 'card',
            'captured'          => $status === 'captured',
            'email'             => 'buyer@example.com',
            'contact'           => '+919000090000',
            'card_id'           => 'card_FAKE',
            'card'              => ['last4' => '1111', 'network' => 'Visa'],
            'error_code'        => $status === 'failed' ? 'BAD_REQUEST_ERROR' : null,
            'error_description' => $status === 'failed' ? 'Your payment was declined by the bank.' : null,
            'created_at'        => 1_800_000_000 + count($this->payments),
        ], $extra);

        return $this->payments[$id];
    }

    public function signatureFor(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId . '|' . $paymentId, self::KEY_SECRET);
    }

    /**
     * JSON body of a Razorpay webhook delivery for a payment.
     */
    public function webhookBody(string $event, string $paymentId): string
    {
        $payment = $this->payments[$paymentId];
        $payload = ['payment' => ['entity' => $payment]];

        if ($event === 'order.paid') {
            $payload['order'] = ['entity' => ['id' => $payment['order_id'], 'entity' => 'order', 'status' => 'paid', 'amount_paid' => $payment['amount']]];
        }

        return json_encode([
            'entity'     => 'event',
            'account_id' => 'acc_FAKE',
            'event'      => $event,
            'contains'   => array_keys($payload),
            'payload'    => $payload,
            'created_at' => 1_800_000_100,
        ], JSON_UNESCAPED_SLASHES);
    }

    public function webhookSignature(string $body): string
    {
        return hash_hmac('sha256', $body, self::WEBHOOK_SECRET);
    }

    protected function request(string $method, string $path, ?array $body = null): array
    {
        $this->requests[] = [$method, $path, $body];

        if ($this->offline) {
            throw new PaymentGatewayException('Could not reach Razorpay: simulated outage');
        }

        if ($method === 'POST' && $path === 'orders') {
            $id = 'order_' . strtoupper(bin2hex(random_bytes(7)));

            return $this->orders[$id] = [
                'id'       => $id,
                'entity'   => 'order',
                'amount'   => $body['amount'],
                'currency' => $body['currency'],
                'receipt'  => $body['receipt'],
                'notes'    => $body['notes'],
                'status'   => 'created',
            ];
        }

        if ($method === 'GET' && preg_match('#^payments/(pay_\w+)$#', $path, $m) === 1) {
            return $this->payments[$m[1]] ?? throw new PaymentGatewayException('Razorpay rejected the request (HTTP 400, BAD_REQUEST_ERROR): The id provided does not exist');
        }

        if ($method === 'GET' && preg_match('#^orders/(order_\w+)/payments$#', $path, $m) === 1) {
            $items = array_values(array_filter($this->payments, static fn (array $p): bool => $p['order_id'] === $m[1]));

            return ['entity' => 'collection', 'count' => count($items), 'items' => $items];
        }

        if ($method === 'POST' && preg_match('#^payments/(pay_\w+)/capture$#', $path, $m) === 1) {
            $payment = $this->payments[$m[1]] ?? throw new PaymentGatewayException('Razorpay rejected the request (HTTP 400, BAD_REQUEST_ERROR): The id provided does not exist');

            if ($payment['status'] !== 'authorized' || $payment['amount'] !== $body['amount'] || $payment['currency'] !== $body['currency']) {
                throw new PaymentGatewayException('Razorpay rejected the request (HTTP 400, BAD_REQUEST_ERROR): This payment has already been captured');
            }

            $this->payments[$m[1]]['status']   = 'captured';
            $this->payments[$m[1]]['captured'] = true;

            return $this->payments[$m[1]];
        }

        throw new PaymentGatewayException("Unexpected fake Razorpay request: {$method} {$path}");
    }
}
