<?php

namespace App\Models;

use CodeIgniter\Model;

class OrderModel extends Model
{
    public const PAYMENT_PENDING  = 'pending';
    public const PAYMENT_PAID     = 'paid';
    public const PAYMENT_FAILED   = 'failed';
    public const PAYMENT_REFUNDED = 'refunded';

    public const STATUS_PENDING   = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REFUNDED  = 'refunded';

    protected $table            = 'orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'order_number',
        'user_id',
        'subtotal',
        'discount',
        'total',
        'currency',
        'payment_status',
        'order_status',
        'payment_gateway',
        'gateway_order_id',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'id'               => 'permit_empty|is_natural_no_zero',
        'order_number'     => 'required|string|max_length[50]|is_unique[orders.order_number,id,{id}]',
        'user_id'          => 'required|is_natural_no_zero',
        'subtotal'         => 'required|decimal|greater_than_equal_to[0]',
        'discount'         => 'required|decimal|greater_than_equal_to[0]',
        'total'            => 'required|decimal|greater_than_equal_to[0]',
        'currency'         => 'required|alpha|min_length[3]|max_length[10]',
        'payment_status'   => 'required|in_list[pending,paid,failed,refunded]',
        'order_status'     => 'required|in_list[pending,completed,cancelled,refunded]',
        'payment_gateway'  => 'permit_empty|string|max_length[50]',
        'gateway_order_id' => 'permit_empty|string|max_length[191]',
    ];

    /**
     * Prepares an admin listing query with customer details and item counts.
     */
    public function adminListing(): static
    {
        $orders = $this->db->prefixTable('orders');
        $items  = $this->db->prefixTable('order_items');

        return $this->select('orders.id, orders.order_number, orders.subtotal, orders.discount, orders.total, orders.currency, orders.payment_status, orders.order_status, orders.payment_gateway, orders.gateway_order_id, orders.created_at')
            ->select('users.name AS customer_name, users.email AS customer_email')
            ->select("(SELECT COUNT(*) FROM {$items} WHERE {$items}.order_id = {$orders}.id) AS item_count", false)
            ->join('users', 'users.id = orders.user_id')
            ->orderBy('orders.created_at', 'DESC')
            ->orderBy('orders.id', 'DESC');
    }

    public function findByOrderNumber(string $orderNumber): ?array
    {
        return $this->where('order_number', $orderNumber)->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(string $orderNumber, int $userId): ?array
    {
        return $this->where('order_number', $orderNumber)->where('user_id', $userId)->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByGatewayOrder(string $gateway, string $gatewayOrderId): ?array
    {
        return $this->where('payment_gateway', $gateway)->where('gateway_order_id', $gatewayOrderId)->first();
    }

    /**
     * Unpaid, open orders for exactly one course, newest first — candidates for
     * reuse so repeated "Buy" clicks never create duplicate orders.
     *
     * @return list<array<string, mixed>>
     */
    public function openOrdersForCourse(int $userId, int $courseId): array
    {
        $orders = $this->db->prefixTable('orders');
        $items  = $this->db->prefixTable('order_items');

        return $this->select('orders.*')
            ->join('order_items', 'order_items.order_id = orders.id')
            ->where('orders.user_id', $userId)
            ->where('order_items.course_id', $courseId)
            ->where('orders.order_status', self::STATUS_PENDING)
            ->whereIn('orders.payment_status', [self::PAYMENT_PENDING, self::PAYMENT_FAILED])
            ->where("(SELECT COUNT(*) FROM {$items} WHERE {$items}.order_id = {$orders}.id) = 1", null, false)
            ->orderBy('orders.id', 'DESC')
            ->findAll();
    }

    /**
     * Generates a unique, human-readable order number (e.g., PKH-20261130-A1B2C3D4).
     */
    public function generateOrderNumber(): string
    {
        $date   = gmdate('Ymd');
        $suffix = strtoupper(bin2hex(random_bytes(4)));

        return "PKH-{$date}-{$suffix}";
    }
}
