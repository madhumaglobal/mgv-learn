<?php

use App\Services\VendorSupportService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\MGV;

/**
 * @internal
 */
final class VendorSupportServiceTest extends CIUnitTestCase
{
    public function testVendorDefaultsPointAtMadhumaGlobal(): void
    {
        $mgv             = new MGV();
        $mgv->vendorName = 'Madhuma Global';
        $mgv->vendorUrl  = 'https://madhumaglobal.com';

        $vendor = (new VendorSupportService($mgv))->vendor();

        $this->assertSame('Madhuma Global', $vendor['name']);
        $this->assertSame('https://madhumaglobal.com/', $vendor['url']);
        $this->assertSame('https://madhumaglobal.com/login', $vendor['portalLoginUrl']);
        $this->assertSame('https://madhumaglobal.com/central/tickets', $vendor['portalTicketsUrl']);
        $this->assertSame('https://madhumaglobal.com/services', $vendor['servicesUrl']);
        $this->assertSame('https://madhumaglobal.com/products/mgv-learn', $vendor['productUrl']);
        $this->assertSame('https://madhumaglobal.com/products/mgv-learn/pro', $vendor['proCheckoutUrl']);
    }

    public function testCatalogIncludesLmsAndMadhumaGlobalServices(): void
    {
        $support = new VendorSupportService();
        $slugs   = array_column($support->services(), 'slug');

        $this->assertContains('managed-setup', $slugs);
        $this->assertContains('custom-quote', $slugs);
        $this->assertContains('mgv-setup', $slugs);
        $this->assertContains('custom-apps', $slugs);
        $this->assertContains('ai-chatbots', $slugs);
        $this->assertSame(['upgrade-pro', 'managed-setup', 'custom-quote'], array_column($support->planRequests(), 'slug'));
        $this->assertNotNull($support->findService('custom-themes'));
        $this->assertNull($support->findService('unknown-service'));
    }

    public function testStatusLabelsCoverTicketProgress(): void
    {
        $support = new VendorSupportService();

        $this->assertSame('Open', $support->statusLabel('open'));
        $this->assertSame('In progress', $support->statusLabel('pending'));
        $this->assertSame('Waiting for you', $support->statusLabel('waiting_on_customer'));
        $this->assertSame('Resolved', $support->statusLabel('resolved'));
        $this->assertSame('Closed', $support->statusLabel('closed'));
    }

    public function testVendorConfigCanBeOverridden(): void
    {
        $mgv             = new MGV();
        $mgv->vendorName = 'Example Vendor';
        $mgv->vendorUrl  = 'https://vendor.example';

        $vendor = (new VendorSupportService($mgv))->vendor();

        $this->assertSame('Example Vendor', $vendor['name']);
        $this->assertSame('https://vendor.example/login', $vendor['portalLoginUrl']);
    }
}
