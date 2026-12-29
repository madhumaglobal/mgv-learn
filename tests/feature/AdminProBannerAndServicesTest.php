<?php

use App\Exceptions\ProductProException;
use App\Models\UserModel;
use App\Services\ProductProClient;
use Config\Services;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class AdminProBannerAndServicesTest extends FeatureTestCase
{
    private array $admin;
    private FakeProductProClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin  = $this->createUser(['name' => 'Site Admin', 'email' => 'admin-pro@example.com', 'role' => UserModel::ROLE_ADMIN]);
        $this->client = new FakeProductProClient();
        Services::injectMock('productProClient', $this->client);
        Services::injectMock('productProLicense', new \App\Services\ProductProLicense(client: $this->client));
    }

    public function testFreeAdminPagesAlwaysShowTheUpgradeBannerAndServiceRequests(): void
    {
        $page = $this->actingAs($this->admin)->get('/admin');

        $page->assertOK();
        $page->assertSee('Upgrade to Pro');
        $page->assertSee('Request Setup');
        $page->assertSee('Request Quote');
        $page->assertSee('I have a license');
        $page->assertSee('/products/mgv-learn/pro');
        $page->assertSee('service=managed-setup');
        $page->assertSee('service=custom-quote');
        $page->assertSee('mgv-pro-banner__upgrade');
        $page->assertSee('mgv-pro-banner__setup');
        $page->assertSee('mgv-pro-banner__quote');
        $page->assertSee('Support');
        $page->assertSee('Pro license');
        $page->assertDontSee('/admin/services');
        $page->assertSee('Dismiss');
        $page->assertSee('mgv-pro-banner__dismiss');

        $courses = $this->actingAs($this->admin)->get('/admin/courses');
        $courses->assertOK();
        $courses->assertSee('Upgrade to Pro');
        $courses->assertSee('Request Setup');
        $courses->assertSee('Request Quote');
    }

    public function testSupportPageListsPlanAndProfessionalRequests(): void
    {
        $this->actingAs($this->admin)->get('/admin/services')
            ->assertRedirectTo(url_to('admin.support'));

        $page = $this->actingAs($this->admin)->get('/admin/support');

        $page->assertOK();
        $page->assertSee('Upgrade to Pro');
        $page->assertSee('Request Setup');
        $page->assertSee('Request Quote');
        $page->assertSee('Different service requests');
        $page->assertSee('Custom Apps');
        $page->assertSee('AI chatbots and agents');
        $page->assertSee('mgv-support-service--upgrade');
        $page->assertSee('mgv-support-service--setup');
        $page->assertSee('mgv-support-service--quote');
        $page->assertDontSee('/admin/services');
    }

    public function testActivatingAValidLicenseHidesTheUpgradeBanner(): void
    {
        $this->client->valid = true;

        $this->actingAs($this->admin)->post('/admin/license', [
            'license_key' => 'MGVL-TEST-KEY1-ABCDEFGH',
        ])->assertRedirectTo(url_to('admin.license'));

        $this->assertTrue(service('siteSettings')->hasSecret('pro_license_key'));
        $this->assertSame('MGVL-TEST-KE', service('productProLicense')->prefix());

        $dashboard = $this->actingAs($this->admin)->get('/admin');
        $dashboard->assertOK();
        $dashboard->assertDontSee('This site is on the free MGV Learn edition');
        $dashboard->assertDontSee('I have a license');

        $license = $this->actingAs($this->admin)->get('/admin/license');
        $license->assertSee('Pro is active');
        $license->assertSee('data-vendor-logo');
        $license->assertDontSee('Madhuma Global');

        $this->actingAs($this->admin)->post('/admin/license/remove')->assertRedirectTo(url_to('admin.license'));
        $this->assertFalse(service('siteSettings')->hasSecret('pro_license_key'));

        $afterRemove = $this->actingAs($this->admin)->get('/admin');
        $afterRemove->assertSee('Upgrade to Pro');
    }

    public function testInvalidLicenseKeepsTheUpgradeBanner(): void
    {
        $this->client->valid = false;

        $this->actingAs($this->admin)->post('/admin/license', [
            'license_key' => 'MGVL-NOT-A-REAL-KEY',
        ])->assertRedirectTo(url_to('admin.license'));

        $this->assertFalse(service('siteSettings')->hasSecret('pro_license_key'));

        $page = $this->actingAs($this->admin)->get('/admin');
        $page->assertSee('Upgrade to Pro');
    }

    public function testStudentsCannotOpenServicesOrLicensePages(): void
    {
        $student = $this->createUser(['email' => 'student-pro@example.com']);

        $this->actingAs($student)->get('/admin/services')->assertRedirectTo(url_to('student.dashboard'));
        $this->actingAs($student)->get('/admin/license')->assertRedirectTo(url_to('student.dashboard'));
    }

    public function testDismissingTheUpgradeBannerHidesItForTheRestOfTheDay(): void
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone(app_timezone())))->format('Y-m-d');

        $this->actingAs($this->admin)
            ->post('/admin/pro-banner/dismiss')
            ->assertRedirect();

        service('superglobals')->setCookie('mgv_pro_banner_dismissed_on', $today);

        $page = $this->actingAs($this->admin)->get('/admin');

        $page->assertOK();
        $page->assertDontSee('This site is on the free MGV Learn edition');
        $page->assertDontSee('mgv-pro-banner__upgrade');
    }

    public function testTheUpgradeBannerReturnsTheNextDay(): void
    {
        $yesterday = (new \DateTimeImmutable('now', new \DateTimeZone(app_timezone())))
            ->modify('-1 day')
            ->format('Y-m-d');

        service('superglobals')->setCookie('mgv_pro_banner_dismissed_on', $yesterday);

        $page = $this->actingAs($this->admin)->get('/admin');

        $page->assertOK();
        $page->assertSee('Upgrade to Pro');
        $page->assertSee('This site is on the free MGV Learn edition');
    }
}

final class FakeProductProClient extends ProductProClient
{
    public bool $valid = true;
    public bool $unreachable = false;

    public function validate(string $licenseKey, string $siteUrl): array
    {
        if ($this->unreachable) {
            throw new ProductProException('The license service could not be reached. Please try again.');
        }

        return [
            'valid'      => $this->valid,
            'expires_at' => $this->valid ? '2027-12-21T00:00:00+00:00' : null,
        ];
    }
}
