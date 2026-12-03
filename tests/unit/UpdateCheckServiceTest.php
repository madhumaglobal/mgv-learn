<?php

use App\Services\UpdateCheckService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockCache;

/**
 * @internal
 */
final class UpdateCheckServiceTest extends CIUnitTestCase
{
    public function testNewerStableReleaseIsReportedWithAReleasePageUrl(): void
    {
        $service = $this->service(static fn (): array => [
            'tag_name'    => 'v1.2.0',
            'html_url'    => 'https://evil.example/phish',
            'body'        => "<strong>Security fixes.</strong>\n<script>alert(1)</script> See https://github.com/madhumaglobal/mgv-learn/releases/tag/v1.2.0 on GitHub.",
            'draft'       => false,
            'prerelease'  => false,
        ]);

        $this->assertSame([
            'version' => '1.2.0',
            'url'     => 'https://github.com/madhumaglobal/mgv-learn/releases/tag/v1.2.0',
            'notes'   => 'Security fixes.',
        ], $service->availableUpdate());
    }

    public function testCurrentAndOlderReleasesAreIgnored(): void
    {
        $current = $this->service(static fn (): array => ['tag_name' => 'v1.0.0']);
        $older   = $this->service(static fn (): array => ['tag_name' => 'V0.9.0']);

        $this->assertNull($current->availableUpdate());
        $this->assertNull($older->availableUpdate());
    }

    public function testDraftsPrereleasesAndMalformedTagsAreIgnored(): void
    {
        $draft = $this->service(static fn (): array => ['tag_name' => 'v2.0.0', 'draft' => true]);
        $beta  = $this->service(static fn (): array => ['tag_name' => 'v2.0.0', 'prerelease' => true]);
        $bad   = $this->service(static fn (): array => ['tag_name' => 'latest']);

        $this->assertNull($draft->availableUpdate());
        $this->assertNull($beta->availableUpdate());
        $this->assertNull($bad->availableUpdate());
    }

    public function testAFailedCheckIsCachedForTheRestOfTheDay(): void
    {
        $calls = 0;
        $service = $this->service(static function () use (&$calls): ?array {
            $calls++;

            throw new RuntimeException('GitHub is unreachable');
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
                'url'     => 'https://github.com/madhumaglobal/mgv-learn/releases/tag/v1.4.0',
            ],
        ], UpdateCheckService::CACHE_TTL);

        $calls = 0;
        $service = new UpdateCheckService($cache, static function () use (&$calls): array {
            $calls++;

            return ['tag_name' => 'v9.0.0'];
        }, '1.0.0');

        $this->assertSame([
            'version' => '1.4.0',
            'url'     => 'https://github.com/madhumaglobal/mgv-learn/releases/tag/v1.4.0',
            'notes'   => '',
        ], $service->availableUpdate());
        $this->assertSame(0, $calls);
    }

    public function testForgetDropsTheCachedRelease(): void
    {
        $cache   = new MockCache();
        $service = new UpdateCheckService($cache, static fn (): array => ['tag_name' => 'v2.0.0'], '1.0.0');

        $this->assertNotNull($service->availableUpdate());
        $service->forget();

        $this->assertNull($cache->get(UpdateCheckService::CACHE_KEY));
    }

    public function testTestingDoesNotCallGitHubWhenNoReleaseIsSupplied(): void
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
}
