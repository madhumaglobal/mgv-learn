<?php

use App\Services\InstallationReportService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockCache;

/**
 * @internal
 */
final class InstallationReportServiceTest extends CIUnitTestCase
{
    public function testASuccessfulCheckInStoresTheInstallationKey(): void
    {
        $store = sys_get_temp_dir() . '/mgv-install-' . bin2hex(random_bytes(4)) . '/installation.json';
        $calls = 0;

        $service = new InstallationReportService(
            new MockCache(),
            static function (array $payload) use (&$calls): array {
                $calls++;

                return [
                    'installation_id'  => '01TEST',
                    'installation_key' => 'mgi_test_key',
                    'domain'           => $payload['domain'] ?? null,
                ];
            },
            $store
        );

        $service->report();
        $service->report();

        $this->assertSame(1, $calls);
        $this->assertFileExists($store);
        $this->assertSame('mgi_test_key', json_decode((string) file_get_contents($store), true)['installation_key']);

        @unlink($store);
        @rmdir(dirname($store));
    }

    public function testAFailedCheckInIsNotRetriedOnTheNextPageView(): void
    {
        $calls = 0;
        $cache = new MockCache();
        $service = new InstallationReportService(
            $cache,
            static function () use (&$calls): ?array {
                $calls++;

                throw new RuntimeException('Madhuma Global is unreachable');
            },
            sys_get_temp_dir() . '/mgv-install-missing.json'
        );

        $service->report();
        $again = new InstallationReportService(
            $cache,
            static function () use (&$calls): ?array {
                $calls++;

                return ['installation_key' => 'mgi_later'];
            },
            sys_get_temp_dir() . '/mgv-install-missing.json'
        );
        $again->report();

        $this->assertSame(1, $calls);
        $this->assertNotNull($cache->get(InstallationReportService::CACHE_KEY));
    }

    public function testTestingDoesNotCallMadhumaGlobalWhenNoSenderIsSupplied(): void
    {
        $cache   = new MockCache();
        $service = new InstallationReportService($cache);

        $service->report();

        $this->assertNull($cache->get(InstallationReportService::CACHE_KEY));
    }
}
