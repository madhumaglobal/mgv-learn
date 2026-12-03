<?php

namespace App\Controllers;

use App\Exceptions\PaymentVerificationException;
use App\Libraries\Payments\PaymentGatewayException;
use App\Libraries\Payments\PaymentGatewayInterface;
use App\Models\WebhookEventModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Public webhook endpoint (POST /webhooks/{gateway}).
 *
 * - The signature is checked against the raw request body before anything else.
 * - Each event ID is processed once; redeliveries get 200 without side effects.
 * - Payments are applied only to the internal order that owns their gateway order ID.
 * - Unexpected errors return 500 so the gateway retries; payloads are never logged.
 */
class WebhookController extends BaseController
{
    public function handle(string $gatewayName): ResponseInterface
    {
        $manager = service('payments');

        if (! $manager->has($gatewayName)) {
            return $this->reply(404, 'unknown_gateway');
        }

        $gateway   = $manager->gateway($gatewayName);
        $rawBody   = (string) $this->request->getBody();
        $signature = $this->request->getHeaderLine($gateway->webhookSignatureHeader());

        if (! $gateway->verifyWebhookSignature($rawBody, $signature)) {
            log_message('warning', 'Rejected {gateway} webhook with a missing or invalid signature from {ip}.', [
                'gateway' => $gatewayName, 'ip' => $this->request->getIPAddress(),
            ]);

            return $this->reply(400, 'invalid_signature');
        }

        try {
            $event = $gateway->parseWebhook($rawBody);
        } catch (PaymentGatewayException $e) {
            log_message('warning', 'Unreadable {gateway} webhook: {message}', ['gateway' => $gatewayName, 'message' => $e->getMessage()]);

            return $this->reply(400, 'invalid_payload');
        }

        $eventId = $this->eventId($gateway, $rawBody);
        $events  = model(WebhookEventModel::class);
        $record  = $this->claimEvent($events, $gatewayName, $eventId, $event);

        if ($record === null) {
            return $this->reply(200, 'duplicate');
        }

        $paymentId = $event['payment']['id'] ?? null;

        try {
            if (! in_array($event['type'], $gateway->supportedWebhookEvents(), true) || $event['payment'] === null) {
                $this->finish($events, $record, WebhookEventModel::STATUS_IGNORED, null, $paymentId, 'Event type not handled.');

                return $this->reply(200, 'ignored');
            }

            $result = service('orders')->applyWebhookPayment($gatewayName, $event['payment']);

            if ($result['order'] === null) {
                $this->finish($events, $record, WebhookEventModel::STATUS_IGNORED, null, $paymentId, 'No order matches this gateway order ID.');

                return $this->reply(200, 'ignored');
            }

            $this->finish($events, $record, WebhookEventModel::STATUS_PROCESSED, (int) $result['order']['id'], $paymentId, 'Outcome: ' . $result['outcome']);

            return $this->reply(200, 'processed');
        } catch (PaymentVerificationException $e) {
            log_message('warning', '{gateway} webhook {event} rejected: {message}', ['gateway' => $gatewayName, 'event' => $eventId, 'message' => $e->getMessage()]);
            $this->finish($events, $record, WebhookEventModel::STATUS_IGNORED, null, $paymentId, $e->getMessage());

            return $this->reply(200, 'ignored');
        } catch (\Throwable $e) {
            log_message('error', 'Processing {gateway} webhook {event} failed: {class}: {message}', [
                'gateway' => $gatewayName, 'event' => $eventId, 'class' => $e::class, 'message' => $e->getMessage(),
            ]);
            $this->finish($events, $record, WebhookEventModel::STATUS_FAILED, null, $paymentId, 'Processing error; the gateway will retry.');

            return $this->reply(500, 'error');
        }
    }

    /**
     * Records the event as in progress. Returns null when it was already
     * handled (or is being handled right now) so it is not applied twice.
     *
     * @param array{type: string} $event
     *
     * @return array<string, mixed>|null
     */
    private function claimEvent(WebhookEventModel $events, string $gatewayName, string $eventId, array $event): ?array
    {
        $existing = $events->findEvent($gatewayName, $eventId);

        if ($existing !== null) {
            if ($existing['status'] !== WebhookEventModel::STATUS_FAILED) {
                return null;
            }

            $events->update((int) $existing['id'], [
                'status'   => WebhookEventModel::STATUS_PROCESSING,
                'attempts' => (int) $existing['attempts'] + 1,
            ]);

            return $events->find((int) $existing['id']);
        }

        try {
            $id = $events->insert([
                'gateway'    => $gatewayName,
                'event_id'   => $eventId,
                'event_type' => mb_substr($event['type'], 0, 100),
                'status'     => WebhookEventModel::STATUS_PROCESSING,
                'attempts'   => 1,
            ], true);
        } catch (\Throwable) {
            $id = false; // Unique key: a concurrent delivery of the same event won the race.
        }

        return $id === false ? null : $events->find($id);
    }

    /**
     * @param array<string, mixed> $record
     */
    private function finish(WebhookEventModel $events, array $record, string $status, ?int $orderId, ?string $paymentId, string $message): void
    {
        $events->update((int) $record['id'], [
            'status'             => $status,
            'order_id'           => $orderId,
            'gateway_payment_id' => $paymentId !== null ? mb_substr($paymentId, 0, 191) : null,
            'message'            => mb_substr($message, 0, 255),
            'processed_at'       => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function eventId(PaymentGatewayInterface $gateway, string $rawBody): string
    {
        $header = trim($this->request->getHeaderLine($gateway->webhookEventIdHeader()));

        if ($header !== '' && preg_match('/^[A-Za-z0-9_.:-]{1,191}$/', $header) === 1) {
            return $header;
        }

        return 'sha256:' . hash('sha256', $rawBody);
    }

    private function reply(int $status, string $result): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['status' => $result]);
    }
}
