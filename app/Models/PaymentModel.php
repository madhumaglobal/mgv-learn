<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * One row per gateway payment attempt. `transaction_id` is the gateway payment
 * ID (e.g. pay_XXXX); it is null while a gateway order awaits its first attempt.
 */
class PaymentModel extends Model
{
    public const STATUS_CREATED    = 'created';
    public const STATUS_AUTHORIZED = 'authorized';
    public const STATUS_CAPTURED   = 'captured';
    public const STATUS_FAILED     = 'failed';
    public const STATUS_REFUNDED   = 'refunded';

    public const STATUSES = [
        self::STATUS_CREATED,
        self::STATUS_AUTHORIZED,
        self::STATUS_CAPTURED,
        self::STATUS_FAILED,
        self::STATUS_REFUNDED,
    ];

    public const VERIFIED_VIA_CHECKOUT = 'checkout';
    public const VERIFIED_VIA_WEBHOOK  = 'webhook';
    public const VERIFIED_VIA_API      = 'api';

    /**
     * Keys that must never be persisted inside `payment_response`.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'card',
        'card_number',
        'pan',
        'cvv',
        'cvc',
        'security_code',
        'expiry',
        'exp_month',
        'exp_year',
        'secret',
        'client_secret',
        'api_key',
        'access_token',
        'refresh_token',
        'token',
        'password',
        'authorization',
        'signature',
        'vpa',
        'bank_account',
        'contact',
        'email',
    ];

    protected $table            = 'payments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'order_id',
        'payment_gateway',
        'gateway_order_id',
        'transaction_id',
        'amount',
        'currency',
        'status',
        'signature_verified',
        'verified_via',
        'failure_reason',
        'payment_response',
        'paid_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'order_id'           => 'required|is_natural_no_zero',
        'payment_gateway'    => 'required|string|max_length[50]',
        'gateway_order_id'   => 'permit_empty|string|max_length[191]',
        'transaction_id'     => 'permit_empty|string|max_length[191]',
        'amount'             => 'required|decimal|greater_than_equal_to[0]',
        'currency'           => 'required|alpha|min_length[3]|max_length[10]',
        'status'             => 'required|in_list[created,authorized,captured,failed,refunded]',
        'signature_verified' => 'permit_empty|in_list[0,1]',
        'verified_via'       => 'permit_empty|in_list[checkout,webhook,api]',
        'failure_reason'     => 'permit_empty|string|max_length[255]',
        'payment_response'   => 'permit_empty|string',
        'paid_at'            => 'permit_empty|valid_date[Y-m-d H:i:s]',
    ];

    public const ADMIN_SEARCH_MAX = 100;

    /**
     * Prepares an admin listing query. The stored gateway metadata
     * (`payment_response`) is intentionally excluded.
     */
    public function adminListing(string $search = '', string $status = ''): static
    {
        $this->select('payments.id, payments.order_id, payments.payment_gateway, payments.gateway_order_id, payments.transaction_id, payments.amount, payments.currency, payments.status, payments.signature_verified, payments.paid_at, payments.created_at')
            ->select('orders.order_number, users.name AS customer_name, users.email AS customer_email')
            ->join('orders', 'orders.id = payments.order_id')
            ->join('users', 'users.id = orders.user_id');

        if ($search !== '') {
            $this->groupStart()
                ->like('orders.order_number', $search)
                ->orLike('payments.transaction_id', $search)
                ->orLike('payments.gateway_order_id', $search)
                ->orLike('users.email', $search)
                ->groupEnd();
        }

        if (in_array($status, self::STATUSES, true)) {
            $this->where('payments.status', $status);
        }

        return $this->orderBy('payments.created_at', 'DESC')->orderBy('payments.id', 'DESC');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByGatewayPayment(string $gateway, string $gatewayPaymentId): ?array
    {
        return $this->where('payment_gateway', $gateway)->where('transaction_id', $gatewayPaymentId)->first();
    }

    /**
     * The placeholder row created with a gateway order, before any payment attempt.
     *
     * @return array<string, mixed>|null
     */
    public function findOpenAttempt(int $orderId, string $gateway, string $gatewayOrderId): ?array
    {
        return $this->where('order_id', $orderId)
            ->where('payment_gateway', $gateway)
            ->where('gateway_order_id', $gatewayOrderId)
            ->where('transaction_id', null)
            ->orderBy('id', 'ASC')
            ->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forOrder(int $orderId): array
    {
        return $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();
    }

    /**
     * Decoded safe metadata stored with a payment.
     *
     * @param array<string, mixed> $payment
     *
     * @return array<string, mixed>
     */
    public static function metadata(array $payment): array
    {
        $decoded = json_decode((string) ($payment['payment_response'] ?? ''), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Recursively strips sensitive payment/credential/personal keys before JSON storage.
     *
     * @param array<string, mixed> $payload
     */
    public static function sanitizeResponse(array $payload): string
    {
        $clean = self::stripSensitiveRecursive($payload);

        return json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    /**
     * @param array<int|string, mixed> $data
     *
     * @return array<int|string, mixed>
     */
    private static function stripSensitiveRecursive(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $normalizedKey = strtolower($key);
                $isSensitive   = false;

                foreach (self::SENSITIVE_KEYS as $blocked) {
                    if ($normalizedKey === $blocked || str_contains($normalizedKey, $blocked)) {
                        $isSensitive = true;
                        break;
                    }
                }

                if ($isSensitive) {
                    continue;
                }
            }

            $sanitized[$key] = is_array($value)
                ? self::stripSensitiveRecursive($value)
                : $value;
        }

        return $sanitized;
    }
}
