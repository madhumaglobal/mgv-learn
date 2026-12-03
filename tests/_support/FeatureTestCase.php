<?php

namespace Tests\Support;

use App\Libraries\Payments\PaymentGatewayInterface;
use App\Libraries\Payments\PaymentManager;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\OrderService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Filters;
use Config\Payments;
use Config\Services;

/**
 * Base class for HTTP feature tests that need a migrated database.
 *
 * CSRF is disabled here so tests can focus on behavior; CSRF enforcement
 * itself is covered by CsrfProtectionTest.
 */
abstract class FeatureTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use UsesTemporaryUploads;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    protected bool $disableCsrf = true;

    protected function setUp(): void
    {
        $this->resetServices();

        parent::setUp();

        $this->useTemporaryUploads();

        if ($this->disableCsrf) {
            $filters                    = config(Filters::class);
            $filters->globals['before'] = array_filter(
                $filters->globals['before'],
                static fn ($value, $key): bool => $key !== 'csrf' && $value !== 'csrf',
                ARRAY_FILTER_USE_BOTH
            );
        }

        // Never pick up real gateway credentials from a developer's .env.
        $unconfigured                        = new Payments();
        $unconfigured->razorpayKeyId         = '';
        $unconfigured->razorpayKeySecret     = '';
        $unconfigured->razorpayWebhookSecret = '';
        $unconfigured->razorpayMode          = 'test';
        $this->usePayments($unconfigured);
    }

    /**
     * Swaps the payment configuration (and optionally a gateway instance) used by the app.
     */
    protected function usePayments(Payments $config, ?PaymentGatewayInterface $gateway = null): void
    {
        Factories::injectMock('config', Payments::class, $config);
        Services::injectMock('payments', new PaymentManager($config, $gateway !== null ? [$gateway->name() => $gateway] : []));
        Services::injectMock('orders', new OrderService(Services::payments(), Services::enrollments(), $config));
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryUploads();

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed> The stored user row
     */
    protected function createUser(array $overrides = []): array
    {
        $users = model(UserModel::class);

        $id = $users->insert(array_merge([
            'name'     => 'Test Student',
            'email'    => 'student' . bin2hex(random_bytes(3)) . '@example.com',
            'password' => 'Password123',
            'role'     => UserModel::ROLE_STUDENT,
            'status'   => UserModel::STATUS_ACTIVE,
        ], $overrides), true);

        $this->assertIsInt($id, implode(' ', $users->errors()));

        return $users->find($id);
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return $this
     */
    protected function actingAs(array $user): static
    {
        return $this->withSession([AuthService::SESSION_USER_ID => (int) $user['id']]);
    }
}
