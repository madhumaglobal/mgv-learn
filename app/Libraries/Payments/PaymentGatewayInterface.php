<?php

namespace App\Libraries\Payments;

/**
 * Contract every payment gateway implements. Amounts crossing this interface
 * are integers in the currency's smallest unit (paise, cents, ...).
 *
 * Normalized payment shape returned by fetchPayment()/capturePayment()/parseWebhook():
 *   id, order_id, amount (int), currency, status (created|authorized|captured|failed|refunded),
 *   method, error_code, error_description, metadata (safe subset for storage)
 */
interface PaymentGatewayInterface
{
    /**
     * Short machine name stored with orders and payments, e.g. "razorpay".
     */
    public function name(): string;

    /**
     * Human-readable name for screens, e.g. "Razorpay".
     */
    public function label(): string;

    /**
     * True when credentials are present and consistent, so checkout can start.
     */
    public function isConfigured(): bool;

    /**
     * Configuration summary for the admin panel. Must never contain secret values.
     *
     * @return array{
     *     configured: bool,
     *     mode: string,
     *     public_key: string|null,
     *     secret_set: bool,
     *     webhook_secret_set: bool,
     *     issues: list<string>
     * }
     */
    public function configurationStatus(): array;

    /**
     * Converts a decimal amount (as stored in the database) to the smallest currency unit.
     */
    public function toMinorUnits(string|float $amount, string $currency): int;

    /**
     * Converts an amount in the smallest currency unit back to a decimal string.
     */
    public function fromMinorUnits(int $amount, string $currency): string;

    /**
     * Creates an order on the gateway.
     *
     * @param array<string, string> $notes Non-personal reference data
     *
     * @return array{id: string, amount: int, currency: string, status: string}
     *
     * @throws PaymentGatewayException
     */
    public function createOrder(int $amount, string $currency, string $receipt, array $notes = []): array;

    /**
     * Verifies the signature Checkout returns after a successful payment.
     * $gatewayOrderId must come from our database, never from the browser.
     */
    public function verifyPaymentSignature(string $gatewayOrderId, string $gatewayPaymentId, string $signature): bool;

    /**
     * @return array<string, mixed> Normalized payment
     *
     * @throws PaymentGatewayException
     */
    public function fetchPayment(string $gatewayPaymentId): array;

    /**
     * All payment attempts made against a gateway order.
     *
     * @return list<array<string, mixed>> Normalized payments
     *
     * @throws PaymentGatewayException
     */
    public function fetchOrderPayments(string $gatewayOrderId): array;

    /**
     * Captures an authorized payment for exactly the given amount.
     *
     * @return array<string, mixed> Normalized payment
     *
     * @throws PaymentGatewayException
     */
    public function capturePayment(string $gatewayPaymentId, int $amount, string $currency): array;

    /**
     * Request header carrying the webhook signature.
     */
    public function webhookSignatureHeader(): string;

    /**
     * Request header carrying the gateway's unique event ID (used for idempotency).
     */
    public function webhookEventIdHeader(): string;

    /**
     * Verifies a webhook delivery against the raw, unparsed request body.
     */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool;

    /**
     * Parses a verified webhook body.
     *
     * @return array{type: string, payment: array<string, mixed>|null, gateway_order_id: string|null}
     *
     * @throws PaymentGatewayException When the body is not a valid event
     */
    public function parseWebhook(string $rawBody): array;

    /**
     * Event types this application acts on.
     *
     * @return list<string>
     */
    public function supportedWebhookEvents(): array;

    /**
     * Options handed to the gateway's browser checkout. Public values only.
     *
     * @param array<string, mixed> $order    Internal order row (with gateway_order_id)
     * @param array<string, mixed> $customer name, email
     * @param array<string, mixed> $display  business name, description, theme color
     *
     * @return array<string, mixed>
     */
    public function checkoutOptions(array $order, array $customer, array $display): array;

    /**
     * URL of the gateway's checkout script.
     */
    public function checkoutScriptUrl(): string;
}
