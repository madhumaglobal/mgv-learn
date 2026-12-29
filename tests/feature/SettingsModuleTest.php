<?php

use App\Libraries\UploadStorage;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\SettingModel;
use App\Models\UserModel;
use App\Services\SettingsService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Encryption;
use Config\Payments;
use Config\Services;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class SettingsModuleTest extends FeatureTestCase
{
    use CourseFixtures;
    private array $admin;
    private array $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->createUser(['name' => 'Site Admin', 'email' => 'admin@settings.test', 'role' => UserModel::ROLE_ADMIN]);
        $this->student = $this->createUser(['name' => 'Test Student', 'email' => 'student@settings.test']);

        // Ensure an encryption key is configured for encrypted-secret tests.
        $enc      = new Encryption();
        $enc->key = 'hex2bin:' . bin2hex(random_bytes(32));
        Factories::injectMock('config', Encryption::class, $enc);
        Services::resetSingle('encrypter');
    }

    public function testDefaultsAreUsedWhenSettingsAreNotConfigured(): void
    {
        $settings = service('siteSettings');

        $this->assertSame('MGV Learn', $settings->get('site_name'));
        $this->assertSame('USD', $settings->get('default_currency'));
        $this->assertSame('', $settings->currencySymbol());
        $this->assertSame(SettingsService::DEFAULT_BRAND_COLOR, $settings->brandColor());
        $this->assertSame(SettingsService::DEFAULT_SECONDARY_COLOR, $settings->secondaryColor());
        $this->assertSame(SettingsService::TAX_DISPLAY_NONE, $settings->taxDisplay());
        $this->assertSame('', $settings->taxDisplayNote());
        $this->assertSame(CourseModel::ACCESS_FREE, $settings->defaultCourseAccess());
        $this->assertSame(EnrollmentModel::STATUS_ACTIVE, $settings->defaultEnrollmentStatus());
        $this->assertTrue($settings->registrationEnabled());
        $this->assertNull($settings->siteLogo());
        $this->assertNull($settings->siteFavicon());
        $this->assertNotEmpty($settings->siteUrl());

        $home = $this->get('/');
        $home->assertOK();
        $home->assertSee('MGV Learn');
        $home->assertSee('mg-logo.png');
        $home->assertSee('mg-favicon.png');
    }

    public function testGeneralAndBrandingSettingsSaveAndRenderAcrossPublicSite(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'Nimbus Learning',
            'site_tagline'         => 'Cloud-first courses',
            'site_url'             => 'https://learn.nimbus.example',
            'support_email'        => 'hello@nimbus.example',
            'contact_phone'        => '+91 98765 43210',
            'brand_color'          => '#059669',
            'secondary_color'      => '#1e293b',
            'footer_text'          => '© 2026 Nimbus <b>Academy</b> — All rights reserved.',
            'default_currency'     => 'INR',
            'currency_symbol'      => '₹',
            'tax_display'          => 'inclusive',
            'registration_enabled' => '1',
        ])->assertSessionHas('success', 'Settings saved.');

        $settings = service('siteSettings');
        $this->assertSame('https://learn.nimbus.example', $settings->siteUrl());
        $this->assertSame('+91 98765 43210', $settings->contactPhone());
        $this->assertSame('#059669', $settings->brandColor());
        $this->assertSame('#1e293b', $settings->secondaryColor());
        $this->assertSame('₹', $settings->currencySymbol());
        $this->assertSame('Prices include applicable taxes.', $settings->taxDisplayNote());

        $this->withSession([]);

        $home = $this->get('/');
        $home->assertOK();
        $home->assertSee('--mgv-primary:#059669');
        $home->assertSee('--mgv-secondary:#1e293b');
        $home->assertSee('+91 98765 43210');
        $home->assertSee('Nimbus &lt;b&gt;Academy&lt;/b&gt;');
        $home->assertDontSee('<b>Academy</b>');

        $contact = $this->get('/contact');
        $contact->assertOK();
        $contact->assertSee('+91 98765 43210');
        $contact->assertSee('hello@nimbus.example');
    }

    public function testWhatsappButtonShowsInFooterOnlyWhenConfigured(): void
    {
        $this->withSession([]);
        $this->get('/')->assertDontSee('mgv-whatsapp-fab');

        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'whatsapp_number'      => '+91 98765 43210',
            'whatsapp_message'     => 'Hi, I need help',
            'default_currency'     => 'USD',
            'tax_display'          => 'none',
            'registration_enabled' => '1',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->withSession([]);
        $home = $this->get('/');
        $home->assertSee('mgv-whatsapp-fab');
        $home->assertSee('https://wa.me/919876543210?text=Hi%2C%20I%20need%20help');

        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'whatsapp_number'      => '',
            'default_currency'     => 'USD',
            'tax_display'          => 'none',
            'registration_enabled' => '1',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->withSession([]);
        $this->get('/')->assertDontSee('mgv-whatsapp-fab');
    }

    public function testSocialLinksAppearInFooterOnlyForConfiguredHttpProfiles(): void
    {
        $this->withSession([]);
        $this->assertStringNotContainsString('mgv-social', $this->get('/')->getBody());

        $base = [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'USD',
            'tax_display'          => 'none',
            'registration_enabled' => '1',
        ];

        $this->actingAs($this->admin)->post('/admin/settings', $base + [
            'social_youtube'  => 'https://youtube.com/@mgv',
            'social_x'        => 'https://x.com/mgv',
            'social_telegram' => 'https://t.me/mgv',
            'whatsapp_number' => '+91 98765 43210',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->withSession([]);
        $body = html_entity_decode($this->get('/')->getBody(), ENT_QUOTES);

        $this->assertStringContainsString('href="https://youtube.com/@mgv"', $body);
        $this->assertStringContainsString('href="https://x.com/mgv"', $body);
        $this->assertStringContainsString('href="https://t.me/mgv"', $body);
        $this->assertStringContainsString('href="https://wa.me/919876543210"', $body);
        $this->assertStringContainsString('aria-label="Telegram"', $body);
        $this->assertStringNotContainsString('aria-label="Facebook"', $body);

        $this->actingAs($this->admin)->post('/admin/settings', $base + [
            'social_facebook' => 'javascript:alert(1)',
        ])->assertRedirectTo(url_to('admin.settings'));

        $this->assertArrayHasKey('social_facebook', session('_ci_validation_errors') ?? []);
    }

    public function testCurrencySymbolAndTaxDisplayNoteAppearWithoutTaxCalculation(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'INR',
            'currency_symbol'      => '₹',
            'tax_display'          => 'exclusive',
            'registration_enabled' => '1',
        ])->assertSessionHas('success', 'Settings saved.');

        $course = $this->createCourse($this->admin, [
            'title'       => 'Advanced PHP',
            'slug'        => 'advanced-php',
            'access_type' => CourseModel::ACCESS_PAID,
            'price'       => '1499.00',
            'status'      => CourseModel::STATUS_PUBLISHED,
        ]);

        $this->withSession([]);
        $page = $this->get('/courses/' . $course['slug']);
        $page->assertOK();
        $page->assertSee('₹1,499.00');
        $page->assertSee('Prices exclude applicable taxes.');
    }

    public function testLogoAndFaviconUploadsAreReencodedServedAndRemovable(): void
    {
        $storage = service('uploadStorage');
        $logoTmp = $this->makePng(400, 120, '<?php echo "evil"; ?>');
        $favTmp  = $this->makePng(128, 128, '<?php echo "evil"; ?>');

        $logoName = $storage->storeLogo(new UploadedFile($logoTmp, 'logo.php.png', 'image/png', filesize($logoTmp), UPLOAD_ERR_OK));
        $favName  = $storage->storeFavicon(new UploadedFile($favTmp, 'fav.png', 'image/png', filesize($favTmp), UPLOAD_ERR_OK));

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $logoName);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $favName);

        $logoPath = $storage->path(UploadStorage::SITE_BRANDING, $logoName);
        $favPath  = $storage->path(UploadStorage::SITE_BRANDING, $favName);
        $this->assertNotNull($logoPath);
        $this->assertNotNull($favPath);
        $this->assertStringNotContainsString('<?php', (string) file_get_contents($logoPath));
        $this->assertSame([64, 64], array_slice(getimagesize($favPath), 0, 2));

        // Unreferenced asset is not served.
        $notFound = false;
        try {
            $this->get('/media/site/' . $logoName);
        } catch (PageNotFoundException) {
            $notFound = true;
        }
        $this->assertTrue($notFound);

        // Save in settings and verify serving + HTML rendering.
        service('siteSettings')->save([
            'site_logo'    => $logoName,
            'site_favicon' => $favName,
        ]);

        $assetResponse = $this->get('/media/site/' . $logoName);
        $assetResponse->assertStatus(200);
        $assetResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $assetResponse->assertHeader('Content-Type', 'image/png');

        $home = $this->get('/');
        $home->assertOK();
        $home->assertSee('/media/site/' . str_replace('.', '-', $logoName));
        $home->assertSee('rel="icon"');
        $home->assertSee('/media/site/' . str_replace('.', '-', $favName));

        // Removing via settings form deletes the stored files.
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'           => 'MGV Learn',
            'default_currency'    => 'USD',
            'registration_enabled' => '1',
            'remove_site_logo'    => '1',
            'remove_site_favicon' => '1',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->assertNull(service('siteSettings')->siteLogo());
        $this->assertNull(service('siteSettings')->siteFavicon());
        $this->assertNull($storage->path(UploadStorage::SITE_BRANDING, $logoName));
        $this->assertNull($storage->path(UploadStorage::SITE_BRANDING, $favName));
    }

    public function testGatewaySecretsAreEncryptedInDatabaseAndNeverExposedInHtml(): void
    {
        $keySecret     = 'super_secret_razorpay_key_999';
        $webhookSecret = 'super_secret_webhook_token_888';

        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'                   => 'MGV Learn',
            'default_currency'            => 'INR',
            'registration_enabled'        => '1',
            'payment_gateway'             => 'razorpay',
            'razorpay_mode'               => 'test',
            'razorpay_key_id'             => 'rzp_test_DbSavedKey1234',
            'razorpay_key_secret'         => $keySecret,
            'razorpay_webhook_secret'     => $webhookSecret,
            'razorpay_capture_authorized' => '0',
        ])->assertSessionHas('success', 'Settings saved.');

        // Raw database value must be encrypted, never plaintext.
        $rawKeySecret     = model(SettingModel::class)->getValue('razorpay_key_secret');
        $rawWebhookSecret = model(SettingModel::class)->getValue('razorpay_webhook_secret');
        $this->assertNotNull($rawKeySecret);
        $this->assertStringStartsWith('enc:', $rawKeySecret);
        $this->assertStringNotContainsString($keySecret, $rawKeySecret);
        $this->assertStringStartsWith('enc:', (string) $rawWebhookSecret);
        $this->assertStringNotContainsString($webhookSecret, (string) $rawWebhookSecret);

        // Public SettingsService accessors must never return secrets.
        $settings = service('siteSettings');
        $this->assertArrayNotHasKey('razorpay_key_secret', $settings->all());
        $this->assertArrayNotHasKey('razorpay_webhook_secret', $settings->all());
        $this->assertNull($settings->get('razorpay_key_secret'));
        $this->assertTrue($settings->hasSecret('razorpay_key_secret'));
        $this->assertSame($keySecret, $settings->secret('razorpay_key_secret'));
        $this->assertSame($webhookSecret, $settings->secret('razorpay_webhook_secret'));

        // applyPaymentSettings() fills empty Payments config from DB.
        $empty   = new Payments();
        $empty->razorpayKeyId = '';
        $empty->razorpayKeySecret = '';
        $empty->razorpayWebhookSecret = '';
        $applied = $settings->applyPaymentSettings($empty);

        $this->assertSame('rzp_test_DbSavedKey1234', $applied->razorpayKeyId);
        $this->assertSame($keySecret, $applied->razorpayKeySecret);
        $this->assertSame($webhookSecret, $applied->razorpayWebhookSecret);
        $this->assertFalse($applied->captureAuthorizedPayments);

        // Neither admin settings HTML nor public frontend HTML may ever contain the secrets.
        $adminPage = $this->actingAs($this->admin)->get('/admin/settings');
        $adminPage->assertOK();
        $adminPage->assertSee('Stored (encrypted)');
        $adminPage->assertDontSee($keySecret);
        $adminPage->assertDontSee($webhookSecret);

        $this->withSession([]);
        $publicPage = $this->get('/');
        $publicPage->assertOK();
        $publicPage->assertDontSee($keySecret);
        $publicPage->assertDontSee($webhookSecret);

        // Clearing stored secrets wipes them cleanly.
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'                     => 'MGV Learn',
            'default_currency'              => 'INR',
            'registration_enabled'          => '1',
            'clear_razorpay_key_secret'     => '1',
            'clear_razorpay_webhook_secret' => '1',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->assertFalse(service('siteSettings')->hasSecret('razorpay_key_secret'));
        $this->assertFalse(service('siteSettings')->hasSecret('razorpay_webhook_secret'));
    }

    public function testValidationRejectsInvalidSettingsAndNeverFlashesSecrets(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'                 => 'MGV Learn',
            'site_url'                  => 'javascript:alert(1)',
            'contact_phone'             => '<script>123</script>',
            'secondary_color'           => 'not-a-color',
            'default_currency'          => 'USD',
            'currency_symbol'           => '<b>$</b>',
            'tax_display'               => 'calculate_18_percent',
            'razorpay_mode'             => 'live',
            'razorpay_key_id'           => 'rzp_test_WrongModeKey12',
            'razorpay_key_secret'       => 'never_flash_this_secret',
            'razorpay_webhook_secret'   => 'never_flash_this_webhook',
            'default_course_access'     => 'premium',
            'default_enrollment_status' => 'revoked',
            'registration_enabled'      => '1',
        ])->assertRedirectTo(url_to('admin.settings'));

        $errors = session('_ci_validation_errors') ?? [];
        $this->assertArrayHasKey('site_url', $errors);
        $this->assertArrayHasKey('contact_phone', $errors);
        $this->assertArrayHasKey('secondary_color', $errors);
        $this->assertArrayHasKey('currency_symbol', $errors);
        $this->assertArrayHasKey('tax_display', $errors);
        $this->assertArrayHasKey('razorpay_key_id', $errors);
        $this->assertArrayHasKey('default_course_access', $errors);
        $this->assertArrayHasKey('default_enrollment_status', $errors);

        $oldPost = session('_ci_old_input')['post'] ?? [];
        $this->assertArrayNotHasKey('razorpay_key_secret', $oldPost);
        $this->assertArrayNotHasKey('razorpay_webhook_secret', $oldPost);
    }

    public function testLearningSettingsAffectNewCoursesRegistrationAndDefaultEnrollmentStatus(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'                 => 'MGV Learn',
            'default_currency'          => 'USD',
            'default_course_access'     => 'paid',
            'registration_enabled'      => '0',
            'default_enrollment_status' => 'suspended',
        ])->assertSessionHas('success', 'Settings saved.');

        // New course form defaults to paid.
        $newCourseForm = $this->actingAs($this->admin)->get('/admin/courses/new');
        $newCourseForm->assertOK();
        $this->assertStringContainsString("x-data=\"{ access: 'paid' }\"", (string) $newCourseForm->getBody());

        // Registration page is closed.
        $this->withSession([]);
        $this->get('/register')->assertRedirectTo(url_to('web.login'));

        // Free course enrollment uses suspended status and does not grant immediate player access.
        $course = $this->createCourse($this->admin, [
            'title'       => 'Approval Required Course',
            'slug'        => 'approval-required',
            'access_type' => CourseModel::ACCESS_FREE,
            'status'      => CourseModel::STATUS_PUBLISHED,
        ]);

        $enroll = $this->actingAs($this->student)->post('/student/courses/' . $course['slug'] . '/enroll');
        $enroll->assertRedirectTo(url_to('web.courses.show', $course['slug']));
        $enroll->assertSessionHas('info');

        $record = model(EnrollmentModel::class)->findByUserAndCourse((int) $this->student['id'], (int) $course['id']);
        $this->assertNotNull($record);
        $this->assertSame(EnrollmentModel::STATUS_SUSPENDED, $record['status']);
    }

    public function testPaymentSettingsDoNotMixEnvAndDatabaseCredentialsAndRequireHttpsForLiveMode(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'INR',
            'registration_enabled' => '1',
            'payment_gateway'      => 'razorpay',
            'razorpay_mode'        => 'test',
            'razorpay_key_id'      => 'rzp_test_DbKey12345',
            'razorpay_key_secret'  => 'db_secret_value',
        ])->assertSessionHas('success', 'Settings saved.');

        // If Key ID is partially provided in env without Key Secret, DB Key Secret must not be mixed in.
        $partialEnv                    = new Payments();
        $partialEnv->razorpayKeyId     = 'rzp_test_EnvOnlyKey';
        $partialEnv->razorpayKeySecret = '';
        $partialEnv->razorpayMode      = 'test';

        $resolved = service('siteSettings')->applyPaymentSettings($partialEnv);
        $this->assertSame('rzp_test_EnvOnlyKey', $resolved->razorpayKeyId);
        $this->assertSame('', $resolved->razorpayKeySecret);

        // Live mode cannot be saved when app.baseURL is non-HTTPS.
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'INR',
            'registration_enabled' => '1',
            'payment_gateway'      => 'razorpay',
            'razorpay_mode'        => 'live',
            'razorpay_key_id'      => 'rzp_live_LiveKey12345',
            'razorpay_key_secret'  => 'live_secret_value',
        ])->assertRedirectTo(url_to('admin.settings'));

        $errors = session('_ci_validation_errors') ?? [];
        $this->assertArrayHasKey('razorpay_mode', $errors);
    }
}
