<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Processed gateway webhook deliveries, keyed by the gateway's event ID so a
 * redelivered event is never applied twice. Payloads are not stored.
 */
class WebhookEventModel extends Model
{
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PROCESSED  = 'processed';
    public const STATUS_IGNORED    = 'ignored';
    public const STATUS_FAILED     = 'failed';

    protected $table            = 'webhook_events';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'gateway',
        'event_id',
        'event_type',
        'status',
        'order_id',
        'gateway_payment_id',
        'message',
        'attempts',
        'processed_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'gateway'            => 'required|string|max_length[50]',
        'event_id'           => 'required|string|max_length[191]',
        'event_type'         => 'required|string|max_length[100]',
        'status'             => 'required|in_list[processing,processed,ignored,failed]',
        'order_id'           => 'permit_empty|is_natural_no_zero',
        'gateway_payment_id' => 'permit_empty|string|max_length[191]',
        'message'            => 'permit_empty|string|max_length[255]',
    ];

    /**
     * @return array<string, mixed>|null
     */
    public function findEvent(string $gateway, string $eventId): ?array
    {
        return $this->where('gateway', $gateway)->where('event_id', $eventId)->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forOrder(int $orderId): array
    {
        return $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();
    }
}
