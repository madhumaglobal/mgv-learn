<?php

use App\Exceptions\UpdateException;
use App\Models\UserModel;
use App\Services\ReleaseUpdater;
use App\Services\UpdateCheckService;
use CodeIgniter\Test\Mock\MockCache;
use Config\Services;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class UpdatesInstallTest extends FeatureTestCase
{
    public function testUpdateNowInstallsTheReleaseFromTheNotice(): void
    {
        $admin = $this->createUser(['role' => UserModel::ROLE_ADMIN]);
        $check = $this->releaseCheck();
        $updater = new class extends ReleaseUpdater {
            public ?string $installed = null;

            public function install(string $version): void
            {
                $this->installed = $version;
            }

            public function recoverIfNeeded(): void
            {
            }
        };

        Services::injectMock('updateCheck', $check);
        Services::injectMock('releaseUpdater', $updater);

        $response = $this->actingAs($admin)->post('/admin/updates/install');

        $response->assertRedirectTo(url_to('admin.updates'));
        $response->assertSessionHas('success', 'MGV Learn 9.9.9 is installed. A backup of the previous release was saved first.');
        $this->assertSame('9.9.9', $updater->installed);
        $this->assertSame(1, $check->forgotten);
    }

    public function testAFailedInstallShowsTheRestoreMessage(): void
    {
        $admin = $this->createUser(['role' => UserModel::ROLE_ADMIN]);
        Services::injectMock('updateCheck', $this->releaseCheck());
        Services::injectMock('releaseUpdater', new class extends ReleaseUpdater {
            public function install(string $version): void
            {
                throw new UpdateException('The update did not finish, so this site was restored to the previous release.');
            }

            public function recoverIfNeeded(): void
            {
            }
        });

        $response = $this->actingAs($admin)->post('/admin/updates/install');

        $response->assertRedirectTo(url_to('admin.updates'));
        $response->assertSessionHas('error', 'The update did not finish, so this site was restored to the previous release.');
    }

    public function testInstallDoesNothingWhenTheSiteIsCurrent(): void
    {
        $admin = $this->createUser(['role' => UserModel::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->post('/admin/updates/install');

        $response->assertRedirectTo(url_to('admin.updates'));
        $response->assertSessionHas('error', 'There is no update to install.');
    }

    private function releaseCheck(): UpdateCheckService
    {
        return new class(new MockCache(), static fn (): array => [
            'latest_version' => '9.9.9',
            'latest_release' => [
                'version'   => '9.9.9',
                'changelog' => 'Fixes the header.',
            ],
        ], '1.0.0') extends UpdateCheckService {
            public int $forgotten = 0;

            public function forget(): void
            {
                $this->forgotten++;
                parent::forget();
            }
        };
    }
}
