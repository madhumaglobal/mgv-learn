<?php

use App\Libraries\Payments\PaymentGatewayException;
use App\Libraries\Payments\PaymentManager;
use App\Libraries\Payments\RazorpayGateway;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Payments;

/**
 * @internal
 */
final class RazorpayGatewayTest extends CIUnitTestCase
{
    public function testPaymentSignatureUsesOrderIdPipePaymentId(): void
    {
        $gateway = new RazorpayGateway($this->config());
        $valid   = hash_hmac('sha256', 'order_ABC123|pay_XYZ789', 'key_secret_value');

        $this->assertTrue($gateway->verifyPaymentSignature('order_ABC123', 'pay_XYZ789', $valid));
        $this->assertFalse($gateway->verifyPaymentSignature('order_OTHER', 'pay_XYZ789', $valid));
        $this->assertFalse($gateway->verifyPaymentSignature('order_ABC123', 'pay_OTHER', $valid));
        $this->assertFalse($gateway->verifyPaymentSignature('order_ABC123', 'pay_XYZ789', ''));
        $this->assertFalse($gateway->verifyPaymentSignature('order_ABC123', 'pay_XYZ789', hash_hmac('sha256', 'order_ABC123|pay_XYZ789', 'wrong')));
    }

    public function testWebhookSignatureCoversTheExactRawBody(): void
    {
        $gateway = new RazorpayGateway($this->config());
        $body    = '{"event":"payment.captured","payload":{}}';

        $this->assertTrue($gateway->verifyWebhookSignature($body, hash_hmac('sha256', $body, 'webhook_secret_value')));
        $this->assertFalse($gateway->verifyWebhookSignature($body . ' ', hash_hmac('sha256', $body, 'webhook_secret_value')));
        $this->assertFalse($gateway->verifyWebhookSignature($body, hash_hmac('sha256', $body, 'key_secret_value')));

        $noSecret = new RazorpayGateway($this->config(['razorpayWebhookSecret' => '']));
        $this->assertFalse($noSecret->verifyWebhookSignature($body, hash_hmac('sha256', $body, '')));
    }

    public function testAmountsConvertToTheSmallestCurrencyUnit(): void
    {
        $gateway = new RazorpayGateway($this->config());

        $this->assertSame(49900, $gateway->toMinorUnits('499.00', 'INR'));
        $this->assertSame(1999, $gateway->toMinorUnits('19.99', 'usd'));
        $this->assertSame(29, $gateway->toMinorUnits(0.29, 'USD'));
        $this->assertSame(1500, $gateway->toMinorUnits('1500.00', 'JPY'));
        $this->assertSame(12340, $gateway->toMinorUnits('12.34', 'KWD'));
        $this->assertSame('499.00', $gateway->fromMinorUnits(49900, 'INR'));
        $this->assertSame('1500.00', $gateway->fromMinorUnits(1500, 'JPY'));
        $this->assertSame('12.34', $gateway->fromMinorUnits(12340, 'KWD'));
    }

    public function testConfigurationRequiresMatchingKeysAndMode(): void
    {
        $this->assertTrue((new RazorpayGateway($this->config()))->isConfigured());
        $this->assertFalse((new RazorpayGateway($this->config(['razorpayKeyId' => ''])))->isConfigured());
        $this->assertFalse((new RazorpayGateway($this->config(['razorpayKeySecret' => ''])))->isConfigured());
        $this->assertFalse((new RazorpayGateway($this->config(['razorpayMode' => 'live'])))->isConfigured());
        $this->assertFalse((new RazorpayGateway($this->config(['razorpayMode' => 'sandbox'])))->isConfigured());
        $this->assertFalse((new RazorpayGateway($this->config([
            'razorpayMode'  => 'live',
            'razorpayKeyId' => 'rzp_live_Abc123456789',
            'appBaseUrl'    => 'http://courses.example.com/',
        ])))->isConfigured(), 'Live mode must reject plain HTTP URLs');
        $this->assertFalse((new RazorpayGateway($this->config([
            'razorpayMode'  => 'live',
            'razorpayKeyId' => 'rzp_live_Abc123456789',
            'appBaseUrl'    => 'https://localhost/',
        ])))->isConfigured(), 'Live mode must reject localhost URLs');
        $this->assertTrue((new RazorpayGateway($this->config([
            'razorpayMode'  => 'live',
            'razorpayKeyId' => 'rzp_live_Abc123456789',
            'appBaseUrl'    => 'https://courses.example.com/',
        ])))->isConfigured());

        // A missing webhook secret is reported but does not disable checkout.
        $gateway = new RazorpayGateway($this->config(['razorpayWebhookSecret' => '']));
        $this->assertTrue($gateway->isConfigured());
        $this->assertStringContainsString('RAZORPAY_WEBHOOK_SECRET', implode(' ', $gateway->configurationStatus()['issues']));
    }

    public function testConfigurationStatusNeverContainsSecrets(): void
    {
        $status = (new RazorpayGateway($this->config()))->configurationStatus();
        $dump   = json_encode($status);

        $this->assertStringNotContainsString('key_secret_value', $dump);
        $this->assertStringNotContainsString('webhook_secret_value', $dump);
        $this->assertStringNotContainsString('rzp_test_Abc123456789', $dump, 'Key ID is shown masked');
        $this->assertStringStartsWith('rzp_test_', $status['public_key']);
        $this->assertStringEndsWith('6789', $status['public_key']);
        $this->assertTrue($status['secret_set']);
        $this->assertTrue($status['webhook_secret_set']);
    }

    public function testCheckoutOptionsExposeOnlyPublicValues(): void
    {
        $options = (new RazorpayGateway($this->config()))->checkoutOptions(
            ['total' => '499.00', 'currency' => 'INR', 'gateway_order_id' => 'order_ABC123', 'order_number' => 'PKH-20261201-AAAAAAAA'],
            ['name' => 'Asha', 'email' => 'asha@example.com'],
            ['business_name' => 'Pankh LMS', 'description' => '— Flight Basics', 'theme_color' => '#4f46e5']
        );

        $this->assertSame('rzp_test_Abc123456789', $options['key']);
        $this->assertSame(49900, $options['amount']);
        $this->assertSame('order_ABC123', $options['order_id']);
        $this->assertSame('Flight Basics', $options['description'], 'Description must start with an alphanumeric character');
        $dump = json_encode($options);
        $this->assertStringNotContainsString('key_secret_value', $dump);
        $this->assertStringNotContainsString('webhook_secret_value', $dump);
    }

    public function testParseWebhookNormalizesThePaymentAndDropsPersonalData(): void
    {
        $event = (new RazorpayGateway($this->config()))->parseWebhook(json_encode([
            'event'   => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_1', 'order_id' => 'order_1', 'amount' => 49900, 'currency' => 'INR', 'status' => 'captured',
                'method' => 'upi', 'vpa' => 'asha@upi', 'email' => 'asha@example.com', 'contact' => '+919000090000',
            ]]],
        ]));

        $this->assertSame('payment.captured', $event['type']);
        $this->assertSame('order_1', $event['gateway_order_id']);
        $this->assertSame(49900, $event['payment']['amount']);
        $this->assertSame('captured', $event['payment']['status']);
        $this->assertArrayNotHasKey('vpa', $event['payment']['metadata']);
        $this->assertArrayNotHasKey('email', $event['payment']['metadata']);
        $this->assertArrayNotHasKey('contact', $event['payment']['metadata']);

        $this->expectException(PaymentGatewayException::class);
        (new RazorpayGateway($this->config()))->parseWebhook('not json');
    }

    public function testApiIsNotCalledWithoutCredentials(): void
    {
        $this->expectException(PaymentGatewayException::class);
        $this->expectExceptionMessage('not configured');

        (new RazorpayGateway($this->config(['razorpayKeySecret' => ''])))->createOrder(49900, 'INR', 'PKH-1');
    }

    public function testManagerResolvesRegisteredGatewaysOnly(): void
    {
        $manager = new PaymentManager($this->config());

        $this->assertInstanceOf(RazorpayGateway::class, $manager->default());
        $this->assertSame($manager->default(), $manager->gateway('razorpay'));
        $this->assertTrue($manager->has('razorpay'));
        $this->assertFalse($manager->has('paypal'));

        $this->expectException(InvalidArgumentException::class);
        $manager->gateway('paypal');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function config(array $overrides = []): Payments
    {
        $config                        = new Payments();
        $config->razorpayKeyId         = 'rzp_test_Abc123456789';
        $config->razorpayKeySecret     = 'key_secret_value';
        $config->razorpayWebhookSecret = 'webhook_secret_value';
        $config->razorpayMode          = 'test';

        foreach ($overrides as $key => $value) {
            $config->{$key} = $value;
        }

        return $config;
    }
}
