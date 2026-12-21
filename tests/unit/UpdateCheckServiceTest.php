<?php

use App\Services\UpdateCheckService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockCache;
use Config\MGV;

/**
 * @internal
 */
final class UpdateCheckServiceTest extends CIUnitTestCase
{
    public function testNewerStableReleaseIsReportedWithTheProductPageUrl(): void
    {
        $service = $this->service(static fn (): array => [
            'latest_version'   => '1.2.0',
            'update_available' => true,
            'latest_release'   => [
                'version'   => '1.2.0',
                'changelog' => "<strong>Security fixes.</strong>\n<script>alert(1)</script> See https://github.com/madhumaglobal/mgv-learn/releases/tag/v1.2.0 on GitHub.",
            ],
            'html_url' => 'https://evil.example/phish',
        ]);

        $this->assertSame([
            'version' => '1.2.0',
            'url'     => $this->productPageUrl(),
            'notes'   => 'Security fixes.',
        ], $service->availableUpdate());
    }

    public function testCurrentAndOlderReleasesAreIgnored(): void
    {
        $current = $this->service(static fn (): array => ['latest_version' => '1.0.0']);
        $older   = $this->service(static fn (): array => ['latest_version' => '0.9.0']);

        $this->assertNull($current->availableUpdate());
        $this->assertNull($older->availableUpdate());
    }

    public function testMalformedVersionsAreIgnored(): void
    {
        $bad = $this->service(static fn (): array => ['latest_version' => 'latest']);

        $this->assertNull($bad->availableUpdate());
    }

    public function testAFailedCheckIsCachedForTheRestOfTheDay(): void
    {
        $calls = 0;
        $service = $this->service(static function () use (&$calls): ?array {
            $calls++;

            throw new RuntimeException('Madhuma Global is unreachable');
        });

        $this->assertNull($service->availableUpdate());
        $this->assertNull($service->availableUpdate());
        $this->assertSame(1, $calls);
    }

    public function testACachedReleaseIsNotFetchedAgain(): void
    {
        $cache = new MockCache();
        $cache->save(UpdateCheckService::CACHE_KEY, [
            'update' => [
                'version' => '1.4.0',
                'url'     => $this->productPageUrl(),
            ],
        ], UpdateCheckService::CACHE_TTL);

        $calls = 0;
        $service = new UpdateCheckService($cache, static function () use (&$calls): array {
            $calls++;

            return ['latest_version' => '9.0.0'];
        }, '1.0.0');

        $this->assertSame([
            'version' => '1.4.0',
            'url'     => $this->productPageUrl(),
            'notes'   => '',
        ], $service->availableUpdate());
        $this->assertSame(0, $calls);
    }

    public function testACachedGitHubUrlIsIgnored(): void
    {
        $cache = new MockCache();
        $cache->save(UpdateCheckService::CACHE_KEY, [
            'update' => [
                'version' => '1.4.0',
                'url'     => 'https://github.com/madhumaglobal/mgv-learn/releases/tag/v1.4.0',
            ],
        ], UpdateCheckService::CACHE_TTL);

        $service = new UpdateCheckService($cache, static fn (): array => ['latest_version' => '9.0.0'], '1.0.0');

        $this->assertNull($service->availableUpdate());
    }

    public function testForgetDropsTheCachedRelease(): void
    {
        $cache   = new MockCache();
        $service = new UpdateCheckService($cache, static fn (): array => ['latest_version' => '2.0.0'], '1.0.0');

        $this->assertNotNull($service->availableUpdate());
        $service->forget();

        $this->assertNull($cache->get(UpdateCheckService::CACHE_KEY));
    }

    public function testTestingDoesNotCallMadhumaGlobalWhenNoReleaseIsSupplied(): void
    {
        $cache   = new MockCache();
        $service = new UpdateCheckService($cache, null, '1.0.0');

        $this->assertNull($service->availableUpdate());
        $this->assertNull($cache->get(UpdateCheckService::CACHE_KEY));
    }

    /**
     * @param Closure(): ?array<string, mixed> $fetcher
     */
    private function service(Closure $fetcher): UpdateCheckService
    {
        return new UpdateCheckService(new MockCache(), $fetcher, '1.0.0');
    }

    private function productPageUrl(): string
    {
        $base = rtrim(config(MGV::class)->vendorUrl !== '' ? config(MGV::class)->vendorUrl : 'https://madhumaglobal.com', '/');

        return $base . '/products/mgv-learn';
    }
}
