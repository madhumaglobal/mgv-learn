<?php

use CodeIgniter\Security\Exceptions\SecurityException;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class CsrfProtectionTest extends FeatureTestCase
{
    protected bool $disableCsrf = false;

    public function testFormsRenderACsrfToken(): void
    {
        $this->get('/login')->assertSee('name="pankh_csrf_token"');
        $this->get('/register')->assertSee('name="pankh_csrf_token"');
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->expectException(SecurityException::class);

        $this->post('/login', ['email' => 'someone@example.com', 'password' => 'Password123']);
    }

    public function testPaymentCallbacksRequireCsrfToken(): void
    {
        $student = $this->createUser();

        $this->expectException(SecurityException::class);

        $this->actingAs($student)->post('/student/orders/PKH-20261201-ABCDEF12/verify', ['gateway_payment_id' => 'pay_X', 'signature' => 'abc']);
    }

    public function testGuestCheckoutPostsRequireCsrfToken(): void
    {
        $this->expectException(SecurityException::class);

        $this->post('/checkout/some-paid-course', [
            'name'     => 'Test Buyer',
            'email'    => 'buyer@example.com',
            'password' => 'Password123',
        ]);
    }

    public function testGuestCheckoutLoginPostRequiresCsrfToken(): void
    {
        $this->expectException(SecurityException::class);

        $this->post('/checkout/some-paid-course/login', [
            'login_email'    => 'buyer@example.com',
            'login_password' => 'Password123',
        ]);
    }

    public function testWebhooksAreExemptFromCsrfAndRelyOnTheirSignature(): void
    {
        // Reaches the controller (no SecurityException) and is rejected for the missing signature.
        $this->withBody('{"event":"payment.captured"}')->post('/webhooks/razorpay')->assertStatus(400);
    }
}
