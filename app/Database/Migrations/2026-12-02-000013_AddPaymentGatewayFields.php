<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Online payments (Razorpay Standard Checkout):
 * - orders.payment_gateway / orders.gateway_order_id (one gateway order per internal order)
 * - payments.gateway_order_id, signature_verified, verified_via, failure_reason
 * - payment statuses follow the gateway lifecycle: created, authorized, captured, failed, refunded
 * - webhook_events records every processed webhook delivery for idempotency
 *
 * payments.transaction_id holds the gateway payment ID (e.g. pay_XXXXXXXX).
 */
class AddPaymentGatewayFields extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('orders', [
            'payment_gateway' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'after'      => 'order_status',
            ],
            'gateway_order_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => true,
                'after'      => 'payment_gateway',
            ],
        ]);

        $this->forge->addUniqueKey(['payment_gateway', 'gateway_order_id'], 'uq_orders_gateway_order');
        $this->forge->processIndexes('orders');

        $this->forge->addColumn('payments', [
            'gateway_order_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => true,
                'after'      => 'payment_gateway',
            ],
            'signature_verified' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'after'      => 'status',
            ],
            'verified_via' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
                'after'      => 'signature_verified',
            ],
            'failure_reason' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'after'      => 'verified_via',
            ],
        ]);

        $this->forge->addKey('gateway_order_id', false, false, 'idx_payments_gateway_order');
        $this->forge->processIndexes('payments');

        $this->db->table('payments')->where('status', 'succeeded')->update(['status' => 'captured']);
        $this->db->table('payments')->where('status', 'pending')->update(['status' => 'created']);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'gateway' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'event_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
            ],
            'event_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
            ],
            'order_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
            ],
            'gateway_payment_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => true,
            ],
            'message' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'attempts' => [
                'type'       => 'INT',
                'unsigned'   => true,
                'default'    => 1,
            ],
            'processed_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['gateway', 'event_id'], 'uq_webhook_events_gateway_event');
        $this->forge->addKey('order_id', false, false, 'idx_webhook_events_order');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'SET NULL');

        $attributes = $this->db->DBDriver === 'MySQLi'
            ? ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']
            : [];

        $this->forge->createTable('webhook_events', true, $attributes);
    }

    public function down(): void
    {
        $this->forge->dropTable('webhook_events', true);

        $this->db->table('payments')->where('status', 'captured')->update(['status' => 'succeeded']);
        $this->db->table('payments')->whereIn('status', ['created', 'authorized'])->update(['status' => 'pending']);

        $this->forge->dropKey('payments', 'idx_payments_gateway_order', false);
        $this->forge->dropColumn('payments', ['gateway_order_id', 'signature_verified', 'verified_via', 'failure_reason']);

        $this->forge->dropKey('orders', 'uq_orders_gateway_order', false);
        $this->forge->dropColumn('orders', ['payment_gateway', 'gateway_order_id']);
    }
}
