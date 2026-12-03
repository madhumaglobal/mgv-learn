<?php

namespace App\Libraries\Payments;

use App\Models\PaymentModel;
use Config\Payments;
use Config\Services;

/**
 * Razorpay Standard Checkout over the Orders and Payments REST APIs.
 *
 * Uses CodeIgniter's CURLRequest (no SDK dependency) with HTTP Basic auth
 * (Key ID + Key Secret). The Key Secret and Webhook Secret never leave the
 * server; checkoutOptions() exposes the Key ID only.
 *
 * @see https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/
 */
class RazorpayGateway implements PaymentGatewayInterface
{
    public const NAME = 'razorpay';

    public const WEBHOOK_EVENTS = ['payment.captured', 'payment.failed', 'order.paid'];

    private const ZERO_DECIMAL_CURRENCIES = [
        'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    private const THREE_DECIMAL_CURRENCIES = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    /**
     * Payment entity fields kept as stored metadata. Card, bank account, VPA,
     * email and phone details are deliberately left out.
     */
    private const METADATA_FIELDS = [
        'id', 'entity', 'status', 'method', 'amount', 'currency', 'order_id', 'captured',
        'international', 'amount_refunded', 'refund_status', 'bank', 'wallet',
        'error_code', 'error_description', 'error_source', 'error_step', 'error_reason', 'created_at',
    ];

    public function __construct(protected Payments $config)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function label(): string
    {
        return 'Razorpay';
    }

    public function isConfigured(): bool
    {
        return $this->configurationIssues(false) === [];
    }

    public function configurationStatus(): array
    {
        $keyId = $this->config->razorpayKeyId;

        return [
            'configured'         => $this->isConfigured(),
            'mode'               => $this->config->razorpayMode,
            'public_key'         => $keyId === '' ? null : substr($keyId, 0, 9) . str_repeat('•', 6) . substr($keyId, -4),
            'secret_set'         => $this->config->razorpayKeySecret !== '',
            'webhook_secret_set' => $this->config->razorpayWebhookSecret !== '',
            'issues'             => $this->configurationIssues(true),
        ];
    }

    public function toMinorUnits(string|float $amount, string $currency): int
    {
        $exponent = $this->exponent($currency);
        $value    = round((float) $amount * (10 ** $exponent));

        if ($exponent === 3) {
            // Razorpay requires the last digit of three-decimal amounts to be 0.
            $value = round($value / 10) * 10;
        }

        return (int) $value;
    }

    public function fromMinorUnits(int $amount, string $currency): string
    {
        return number_format($amount / (10 ** $this->exponent($currency)), 2, '.', '');
    }

    public function createOrder(int $amount, string $currency, string $receipt, array $notes = []): array
    {
        if ($amount <= 0) {
            throw new PaymentGatewayException('Order amount must be greater than zero.');
        }

        $response = $this->request('POST', 'orders', [
            'amount'   => $amount,
            'currency' => strtoupper($currency),
            'receipt'  => substr($receipt, 0, 40),
            'notes'    => array_slice(array_map(static fn ($v): string => substr((string) $v, 0, 256), $notes), 0, 15, true),
        ]);

        if (! isset($response['id']) || ! is_string($response['id']) || ! str_starts_with($response['id'], 'order_')) {
            throw new PaymentGatewayException('Razorpay returned an order without a valid ID.');
        }

        if ((int) ($response['amount'] ?? 0) !== $amount || strtoupper((string) ($response['currency'] ?? '')) !== strtoupper($currency)) {
            throw new PaymentGatewayException('Razorpay returned an order with a different amount or currency.');
        }

        return [
            'id'       => $response['id'],
            'amount'   => (int) $response['amount'],
            'currency' => strtoupper((string) $response['currency']),
            'status'   => (string) ($response['status'] ?? 'created'),
        ];
    }

    public function verifyPaymentSignature(string $gatewayOrderId, string $gatewayPaymentId, string $signature): bool
    {
        if ($this->config->razorpayKeySecret === '' || $gatewayOrderId === '' || $gatewayPaymentId === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $gatewayOrderId . '|' . $gatewayPaymentId, $this->config->razorpayKeySecret);

        return hash_equals($expected, strtolower($signature));
    }

    public function fetchPayment(string $gatewayPaymentId): array
    {
        if (preg_match('/^pay_[A-Za-z0-9]+$/', $gatewayPaymentId) !== 1) {
            throw new PaymentGatewayException('Invalid Razorpay payment ID.');
        }

        return $this->normalizePayment($this->request('GET', 'payments/' . $gatewayPaymentId));
    }

    public function fetchOrderPayments(string $gatewayOrderId): array
    {
        if (preg_match('/^order_[A-Za-z0-9]+$/', $gatewayOrderId) !== 1) {
            throw new PaymentGatewayException('Invalid Razorpay order ID.');
        }

        $response = $this->request('GET', 'orders/' . $gatewayOrderId . '/payments');
        $items    = is_array($response['items'] ?? null) ? $response['items'] : [];

        return array_values(array_map(fn (array $item): array => $this->normalizePayment($item), array_filter($items, 'is_array')));
    }

    public function capturePayment(string $gatewayPaymentId, int $amount, string $currency): array
    {
        if (preg_match('/^pay_[A-Za-z0-9]+$/', $gatewayPaymentId) !== 1) {
            throw new PaymentGatewayException('Invalid Razorpay payment ID.');
        }

        return $this->normalizePayment($this->request('POST', 'payments/' . $gatewayPaymentId . '/capture', [
            'amount'   => $amount,
            'currency' => strtoupper($currency),
        ]));
    }

    public function webhookSignatureHeader(): string
    {
        return 'X-Razorpay-Signature';
    }

    public function webhookEventIdHeader(): string
    {
        return 'X-Razorpay-Event-Id';
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        if ($this->config->razorpayWebhookSecret === '' || $rawBody === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $this->config->razorpayWebhookSecret);

        return hash_equals($expected, strtolower(trim($signature)));
    }

    public function parseWebhook(string $rawBody): array
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data) || ! isset($data['event']) || ! is_string($data['event'])) {
            throw new PaymentGatewayException('Webhook body is not a Razorpay event.');
        }

        $paymentEntity = $data['payload']['payment']['entity'] ?? null;
        $orderEntity   = $data['payload']['order']['entity'] ?? null;
        $payment       = is_array($paymentEntity) ? $this->normalizePayment($paymentEntity) : null;

        $gatewayOrderId = $payment['order_id'] ?? (is_array($orderEntity) && isset($orderEntity['id']) ? (string) $orderEntity['id'] : null);

        return [
            'type'             => $data['event'],
            'payment'          => $payment,
            'gateway_order_id' => $gatewayOrderId,
        ];
    }

    public function supportedWebhookEvents(): array
    {
        return self::WEBHOOK_EVENTS;
    }

    public function checkoutOptions(array $order, array $customer, array $display): array
    {
        $description = trim((string) ($display['description'] ?? ''));

        return [
            'key'         => $this->config->razorpayKeyId,
            'amount'      => $this->toMinorUnits((string) $order['total'], (string) $order['currency']),
            'currency'    => strtoupper((string) $order['currency']),
            'name'        => mb_substr((string) ($display['business_name'] ?? ''), 0, 80),
            'description' => mb_substr(preg_replace('/^[^\p{L}\p{N}]+/u', '', $description) ?? '', 0, 250),
            'order_id'    => (string) $order['gateway_order_id'],
            'prefill'     => [
                'name'  => (string) ($customer['name'] ?? ''),
                'email' => (string) ($customer['email'] ?? ''),
            ],
            'notes' => [
                'order_number' => (string) $order['order_number'],
            ],
            'theme' => [
                'color' => (string) ($display['theme_color'] ?? '#4f46e5'),
            ],
            'modal' => [
                'confirm_close' => true,
            ],
        ];
    }

    public function checkoutScriptUrl(): string
    {
        return $this->config->razorpayCheckoutScript;
    }

    /**
     * Sends an authenticated request to the Razorpay API and returns the decoded JSON.
     * Tests override this to simulate the API without network access.
     *
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     *
     * @throws PaymentGatewayException
     */
    protected function request(string $method, string $path, ?array $body = null): array
    {
        if (! $this->isConfigured()) {
            throw new PaymentGatewayException('Razorpay is not configured.');
        }

        $client  = Services::curlrequest([
            'timeout'         => $this->config->razorpayTimeout,
            'connect_timeout' => 10,
        ], null, null, false);
        $options = [
            'auth'        => [$this->config->razorpayKeyId, $this->config->razorpayKeySecret],
            'http_errors' => false,
            'headers'     => ['Accept' => 'application/json'],
        ];

        if ($body !== null) {
            $options['json'] = $body;
        }

        try {
            $response = $client->request($method, rtrim($this->config->razorpayApiBaseUrl, '/') . '/' . ltrim($path, '/'), $options);
        } catch (\Throwable $e) {
            throw new PaymentGatewayException('Could not reach Razorpay: ' . $this->redactSecrets($e->getMessage()), 0, $e);
        }

        $status  = $response->getStatusCode();
        $decoded = json_decode((string) $response->getBody(), true);

        if (! is_array($decoded)) {
            throw new PaymentGatewayException("Razorpay returned an unreadable response (HTTP {$status}).");
        }

        if ($status >= 400 || isset($decoded['error'])) {
            $error = is_array($decoded['error'] ?? null) ? $decoded['error'] : [];

            throw new PaymentGatewayException($this->redactSecrets(sprintf(
                'Razorpay rejected the request (HTTP %d, %s): %s',
                $status,
                (string) ($error['code'] ?? 'UNKNOWN'),
                (string) ($error['description'] ?? 'no description')
            )));
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $payment Razorpay payment entity
     *
     * @return array<string, mixed>
     */
    protected function normalizePayment(array $payment): array
    {
        $status = (string) ($payment['status'] ?? '');

        return [
            'id'                => (string) ($payment['id'] ?? ''),
            'order_id'          => isset($payment['order_id']) ? (string) $payment['order_id'] : null,
            'amount'            => (int) ($payment['amount'] ?? 0),
            'currency'          => strtoupper((string) ($payment['currency'] ?? '')),
            'status'            => in_array($status, PaymentModel::STATUSES, true) ? $status : PaymentModel::STATUS_CREATED,
            'method'            => isset($payment['method']) ? (string) $payment['method'] : null,
            'error_code'        => isset($payment['error_code']) ? (string) $payment['error_code'] : null,
            'error_description' => isset($payment['error_description']) ? (string) $payment['error_description'] : null,
            'metadata'          => array_intersect_key($payment, array_flip(self::METADATA_FIELDS)),
        ];
    }

    public static function isValidLiveUrl(string $url): bool
    {
        $url = trim($url);

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts  = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if ($scheme !== 'https' || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return false;
        }

        foreach (['.local', '.localhost', '.internal'] as $localSuffix) {
            if (str_ends_with($host, $localSuffix)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function configurationIssues(bool $includeWarnings): array
    {
        $issues = [];
        $keyId  = $this->config->razorpayKeyId;
        $mode   = $this->config->razorpayMode;

        if ($keyId === '') {
            $issues[] = 'RAZORPAY_KEY_ID is not set.';
        }

        if ($this->config->razorpayKeySecret === '') {
            $issues[] = 'RAZORPAY_KEY_SECRET is not set.';
        }

        if (! in_array($mode, ['test', 'live'], true)) {
            $issues[] = 'RAZORPAY_MODE must be "test" or "live".';
        } elseif ($keyId !== '' && ! str_starts_with($keyId, 'rzp_' . $mode . '_')) {
            $issues[] = sprintf('RAZORPAY_MODE is "%s" but the Key ID is not a %s key (it should start with rzp_%s_).', $mode, $mode, $mode);
        }

        if ($mode === 'live') {
            if (! self::isValidLiveUrl($this->config->appBaseUrl)) {
                $issues[] = 'Live mode requires a valid HTTPS production URL (app.baseURL).';
            }

            if (ENVIRONMENT === 'development' || (ENVIRONMENT === 'production' && defined('CI_DEBUG') && CI_DEBUG)) {
                $issues[] = 'Live mode requires CI_ENVIRONMENT = production with debug mode disabled.';
            }
        }

        if ($includeWarnings) {
            if ($this->config->razorpayWebhookSecret === '') {
                $issues[] = 'RAZORPAY_WEBHOOK_SECRET is not set, so webhook deliveries are rejected. Payments still confirm through the checkout callback and the "Check payment status" button.';
            }

            if ($mode === 'test' && ENVIRONMENT === 'production') {
                $issues[] = 'Test mode is active on a production site: no real money is collected.';
            }
        }

        return $issues;
    }

    private function redactSecrets(string $message): string
    {
        foreach ([$this->config->razorpayKeyId, $this->config->razorpayKeySecret, $this->config->razorpayWebhookSecret] as $secret) {
            if ($secret !== '' && str_contains($message, $secret)) {
                $message = str_replace($secret, '[redacted]', $message);
            }
        }

        return $message;
    }

    private function exponent(string $currency): int
    {
        $currency = strtoupper($currency);

        return match (true) {
            in_array($currency, self::ZERO_DECIMAL_CURRENCIES, true)  => 0,
            in_array($currency, self::THREE_DECIMAL_CURRENCIES, true) => 3,
            default                                                   => 2,
        };
    }
}
