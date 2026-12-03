<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Payment gateway configuration.
 *
 * Credentials come from environment variables only (RAZORPAY_KEY_ID,
 * RAZORPAY_KEY_SECRET, RAZORPAY_WEBHOOK_SECRET, RAZORPAY_MODE) so they never
 * live in tracked files. Only the Key ID is ever sent to the browser.
 */
class Payments extends BaseConfig
{
    /**
     * Gateway used for new checkouts. Must be a key of $gateways.
     */
    public string $defaultGateway = 'razorpay';

    /**
     * Registered gateways: name => class implementing PaymentGatewayInterface.
     *
     * @var array<string, class-string<\App\Libraries\Payments\PaymentGatewayInterface>>
     */
    public array $gateways = [
        'razorpay' => \App\Libraries\Payments\RazorpayGateway::class,
    ];

    public string $razorpayKeyId = '';

    public string $razorpayKeySecret = '';

    public string $razorpayWebhookSecret = '';

    /**
     * "test" or "live". Must match the Key ID prefix (rzp_test_ / rzp_live_).
     */
    public string $razorpayMode = 'test';

    public string $razorpayApiBaseUrl = 'https://api.razorpay.com/v1/';

    public string $razorpayCheckoutScript = 'https://checkout.razorpay.com/v1/checkout.js';

    /**
     * Seconds to wait for the Razorpay API before giving up.
     */
    public int $razorpayTimeout = 20;

    /**
     * Application base URL used to verify that live mode runs over HTTPS.
     */
    public string $appBaseUrl = '';

    /**
     * When a verified payment is only "authorized" (manual capture accounts),
     * capture it server-side for the exact order amount before granting access.
     * Set to false if you capture payments yourself in the Razorpay Dashboard.
     */
    public bool $captureAuthorizedPayments = true;

    public function __construct()
    {
        parent::__construct();

        $this->razorpayKeyId         = trim((string) (env('RAZORPAY_KEY_ID') ?? $this->razorpayKeyId));
        $this->razorpayKeySecret     = trim((string) (env('RAZORPAY_KEY_SECRET') ?? $this->razorpayKeySecret));
        $this->razorpayWebhookSecret = trim((string) (env('RAZORPAY_WEBHOOK_SECRET') ?? $this->razorpayWebhookSecret));
        $this->razorpayMode          = strtolower(trim((string) (env('RAZORPAY_MODE') ?? $this->razorpayMode)));
        $this->appBaseUrl            = trim((string) (config(App::class)->baseURL ?? $this->appBaseUrl));
    }
}
