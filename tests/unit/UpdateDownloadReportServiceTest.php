<?php

use App\Services\UpdateDownloadReportService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class UpdateDownloadReportServiceTest extends CIUnitTestCase
{
    public function testASuccessfulUpdateSendsTheVersionAndInstallationKey(): void
    {
        $directory = sys_get_temp_dir() . '/mgv-update-download-' . bin2hex(random_bytes(4));
        mkdir($directory, 0755, true);
        $store = $directory . '/installation.json';
        file_put_contents($store, json_encode(['installation_key' => 'mgi_test_key']));
        $sent = null;

        $service = new UpdateDownloadReportService(
            static function (array $payload) use (&$sent): bool {
                $sent = $payload;

                return true;
            },
            $store
        );

        $service->record('1.2.0');

        $this->assertSame('1.2.0', $sent['product_version'] ?? null);
        $this->assertSame('mgi_test_key', $sent['installation_key'] ?? null);

        @unlink($store);
        @rmdir($directory);
    }

    public function testAFailedReportDoesNotThrow(): void
    {
        $calls = 0;
        $service = new UpdateDownloadReportService(
            static function () use (&$calls): bool {
                $calls++;

                throw new RuntimeException('Madhuma Global is unreachable');
            },
            sys_get_temp_dir() . '/mgv-update-download-missing.json'
        );

        $service->record('1.2.0');

        $this->assertSame(1, $calls);
    }

    public function testTestingDoesNotCallMadhumaGlobalWhenNoSenderIsSupplied(): void
    {
        $this->expectNotToPerformAssertions();

        (new UpdateDownloadReportService())->record('1.2.0');
    }
}
