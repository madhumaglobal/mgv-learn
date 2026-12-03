<?php

use App\Models\ContactMessageModel;
use App\Models\SettingModel;
use App\Models\UserModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use Config\Encryption;
use Config\Services;
use Tests\Support\FeatureTestCase;

/**
 * Admin inbox for contact enquiries and the Email settings screen.
 *
 * @internal
 */
final class EnquiriesAndEmailTest extends FeatureTestCase
{
    private array $admin;
    private array $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->createUser(['name' => 'Site Admin', 'email' => 'admin@mail.test', 'role' => UserModel::ROLE_ADMIN]);
        $this->student = $this->createUser(['name' => 'Test Student', 'email' => 'student@mail.test']);

        // No server-level mail settings: the admin screen is in charge.
        config(Email::class)->fromEmail = '';
        config(Email::class)->SMTPHost  = '';
        config(Email::class)->protocol  = 'mail';

        $enc      = new Encryption();
        $enc->key = 'hex2bin:' . bin2hex(random_bytes(32));
        Factories::injectMock('config', Encryption::class, $enc);
        Services::resetSingle('encrypter');

        Services::injectMock('email', new MockEmail(config(Email::class)));
    }

    // ------------------------------------------------------------------
    // Enquiries inbox
    // ------------------------------------------------------------------

    public function testInboxListsEnquiriesAndMarksOpenedOnesAsRead(): void
    {
        $id = $this->enquiry(['name' => 'Priya Nair', 'subject' => 'Batch timings', 'message' => "Hello <script>alert(1)</script>\n\nWhen is the next batch?"]);
        $this->enquiry(['name' => 'Other Person', 'subject' => 'Something else']);

        $list = $this->actingAs($this->admin)->get('/admin/enquiries');
        $list->assertOK();
        $list->assertSee('Priya Nair');
        $list->assertSee('Batch timings');

        $this->assertSame(2, model(ContactMessageModel::class)->unreadCount());

        $show = $this->actingAs($this->admin)->get('/admin/enquiries/' . $id);
        $show->assertOK();
        $body = $show->getBody();
        $this->assertStringContainsString('When is the next batch?', $body);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body, 'Visitor text is escaped.');
        $this->assertStringContainsString('mailto:', $body);

        $this->assertSame(ContactMessageModel::STATUS_READ, model(ContactMessageModel::class)->find($id)['status']);
        $this->assertSame(1, model(ContactMessageModel::class)->unreadCount());
    }

    public function testInboxShowsUnreadBadgeInSidebar(): void
    {
        $this->enquiry();
        $this->enquiry(['email' => 'two@example.com']);

        $body = $this->actingAs($this->admin)->get('/admin')->getBody();

        $this->assertStringContainsString('Enquiries', $body);
        $this->assertMatchesRegularExpression('#rounded-pill ms-auto">2<#', $body);
    }

    public function testInboxFiltersAndSearches(): void
    {
        $read = $this->enquiry(['name' => 'Already Read', 'subject' => 'Old news']);
        model(ContactMessageModel::class)->update($read, ['status' => ContactMessageModel::STATUS_READ]);
        $this->enquiry(['name' => 'Fresh Visitor', 'subject' => 'Brand new']);

        $unread = $this->actingAs($this->admin)->get('/admin/enquiries?status=new')->getBody();
        $this->assertStringContainsString('Fresh Visitor', $unread);
        $this->assertStringNotContainsString('Already Read', $unread);

        $found = $this->actingAs($this->admin)->get('/admin/enquiries?q=Old+news')->getBody();
        $this->assertStringContainsString('Already Read', $found);
        $this->assertStringNotContainsString('Fresh Visitor', $found);

        $this->actingAs($this->admin)->get('/admin/enquiries?q=zzzz-nothing')->assertSee('No matching enquiries');
    }

    public function testAdminCanToggleReadAndDeleteEnquiries(): void
    {
        $id = $this->enquiry();

        $this->actingAs($this->admin)->post("/admin/enquiries/{$id}/read")->assertRedirectTo(url_to('admin.enquiries'));
        $this->assertSame(ContactMessageModel::STATUS_READ, model(ContactMessageModel::class)->find($id)['status']);

        $this->actingAs($this->admin)->post("/admin/enquiries/{$id}/read");
        $this->assertSame(ContactMessageModel::STATUS_NEW, model(ContactMessageModel::class)->find($id)['status']);

        $this->actingAs($this->admin)->post("/admin/enquiries/{$id}/delete")->assertSessionHas('success', 'Enquiry deleted.');
        $this->assertNull(model(ContactMessageModel::class)->find($id));
    }

    public function testMissingEnquiryIs404(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->admin)->get('/admin/enquiries/9999');
    }

    public function testStudentsCannotReachEnquiriesOrEmailSettings(): void
    {
        $id = $this->enquiry();

        $this->actingAs($this->student)->get('/admin/enquiries')->assertRedirect();
        $this->actingAs($this->student)->get('/admin/enquiries/' . $id)->assertRedirect();
        $this->actingAs($this->student)->post("/admin/enquiries/{$id}/delete")->assertRedirect();
        $this->actingAs($this->student)->get('/admin/email')->assertRedirect();
        $this->actingAs($this->student)->post('/admin/email/test', ['test_to' => 'a@example.com'])->assertRedirect();

        $this->assertNotNull(model(ContactMessageModel::class)->find($id));
    }

    // ------------------------------------------------------------------
    // Email settings
    // ------------------------------------------------------------------

    public function testEmailSettingsPageRenders(): void
    {
        $page = $this->actingAs($this->admin)->get('/admin/email');

        $page->assertOK();
        $page->assertSee('Email settings');
        $page->assertSee('smtp_host');
        $page->assertSee('Outgoing email is not set up yet');
    }

    public function testSmtpSettingsAreSavedAndPasswordIsEncrypted(): void
    {
        $this->saveSmtp(['smtp_password' => 'S3cret-Pass!']);

        $this->assertSame('Email settings saved.', session('success'));

        $settings = service('siteSettings');
        $this->assertSame('smtp.example.com', $settings->get('smtp_host'));
        $this->assertTrue($settings->hasSecret('smtp_password'));
        $this->assertNull($settings->get('smtp_password'), 'The password is never exposed as a plain setting.');

        $stored = model(SettingModel::class)->where('setting_key', 'smtp_password')->first();
        $this->assertNotNull($stored);
        $this->assertStringStartsWith('enc:', (string) $stored['setting_value']);
        $this->assertStringNotContainsString('S3cret', (string) $stored['setting_value']);

        $config = service('siteMail')->config();
        $this->assertTrue(service('siteMail')->isConfigured());
        $this->assertSame('smtp', $config->protocol);
        $this->assertSame('smtp.example.com', $config->SMTPHost);
        $this->assertSame(587, $config->SMTPPort);
        $this->assertSame('tls', $config->SMTPCrypto);
        $this->assertSame('mailer-user', $config->SMTPUser);
        $this->assertSame('S3cret-Pass!', $config->SMTPPass);

        $page = $this->actingAs($this->admin)->get('/admin/email')->getBody();
        $this->assertStringNotContainsString('S3cret', $page);
        $this->assertStringContainsString('Leave blank to keep the stored password', $page);
    }

    public function testBlankPasswordKeepsStoredOneAndClearRemovesIt(): void
    {
        $this->saveSmtp(['smtp_password' => 'first-secret']);
        $this->saveSmtp(['smtp_password' => '', 'smtp_host' => 'smtp.changed.example']);

        $this->assertSame('first-secret', service('siteMail')->config()->SMTPPass);
        $this->assertSame('smtp.changed.example', service('siteMail')->config()->SMTPHost);

        $this->saveSmtp(['smtp_password' => '', 'clear_smtp_password' => '1']);

        $this->assertFalse(service('siteSettings')->hasSecret('smtp_password'));
    }

    public function testPasswordIsNotEchoedBackOnValidationErrors(): void
    {
        $this->saveSmtp(['smtp_password' => 'do-not-echo', 'mail_from_email' => 'not-an-email']);

        $this->assertArrayHasKey('mail_from_email', session('_ci_validation_errors'));
        $this->assertArrayNotHasKey('smtp_password', session('_ci_old_input')['post'] ?? []);
        $this->assertFalse(service('siteSettings')->hasSecret('smtp_password'));
    }

    public function testSmtpHostIsRequiredForSmtpAndRejectsGarbage(): void
    {
        $this->saveSmtp(['smtp_host' => '']);
        $this->assertArrayHasKey('smtp_host', session('_ci_validation_errors'));

        $this->saveSmtp(['smtp_host' => "evil.example\r\nBcc: x@example.com"]);
        $this->assertArrayHasKey('smtp_host', session('_ci_validation_errors'));

        $this->saveSmtp(['smtp_port' => '70000']);
        $this->assertArrayHasKey('smtp_port', session('_ci_validation_errors'));
    }

    public function testPhpMailMethodNeedsNoSmtpHost(): void
    {
        $this->saveSmtp(['mail_protocol' => 'mail', 'smtp_host' => '']);

        $this->assertSame('Email settings saved.', session('success'));
        $this->assertTrue(service('siteMail')->isConfigured());
        $this->assertSame('mail', service('siteMail')->config()->protocol);
    }

    public function testServerEnvironmentSettingsTakePrecedenceOverAdminSettings(): void
    {
        $this->saveSmtp(['smtp_password' => 'db-secret']);

        $config            = config(Email::class);
        $config->fromEmail = 'env@example.com';
        $config->protocol  = 'smtp';
        $config->SMTPHost  = 'smtp.env.example';

        $mail = service('siteMail');
        $this->assertTrue($mail->usesEnvironment());
        $this->assertSame('smtp.env.example', $mail->config()->SMTPHost);
        $this->assertNotSame('db-secret', $mail->config()->SMTPPass);

        // Admin posts to the sender fields are ignored while .env is in charge.
        $this->saveSmtp(['smtp_host' => 'smtp.ignored.example']);
        $this->assertSame('smtp.example.com', service('siteSettings')->get('smtp_host'));
    }

    public function testTestEmailIsSentWithSavedSettings(): void
    {
        $this->saveSmtp();

        $result = $this->actingAs($this->admin)->post('/admin/email/test', ['test_to' => 'me@example.com']);
        $result->assertRedirectTo(url_to('admin.email'));
        $result->assertSessionHas('success');

        $archive = service('email')->archive;
        $this->assertStringContainsString('me@example.com', implode(',', (array) $archive['recipients']));
        $this->assertStringContainsString('Test email', (string) $archive['subject']);
        $this->assertStringContainsString('sender@example.com', (string) ($archive['headers']['From'] ?? ''));
    }

    public function testTestEmailReportsFailuresAndMissingConfiguration(): void
    {
        $this->actingAs($this->admin)->post('/admin/email/test', ['test_to' => 'me@example.com'])
            ->assertSessionHas('error');
        $this->assertEmpty(service('email')->archive);

        $this->saveSmtp();
        $mock              = new MockEmail(config(Email::class));
        $mock->returnValue = false;
        Services::injectMock('email', $mock);

        $this->actingAs($this->admin)->post('/admin/email/test', ['test_to' => 'me@example.com']);
        $this->assertStringContainsString('The test email failed', (string) session('error'));

        $this->actingAs($this->admin)->post('/admin/email/test', ['test_to' => 'bogus'])
            ->assertSessionHas('error', 'Enter a valid email address to send the test to.');
    }

    public function testContactOptionsAreSaved(): void
    {
        $this->saveSmtp([
            'contact_notify'       => '0',
            'contact_notify_email' => 'inbox@example.com',
            'contact_autoreply'    => '1',
        ]);

        $contact = service('contact');
        $this->assertFalse($contact->notificationsEnabled());
        $this->assertTrue($contact->autoReplyEnabled());
        $this->assertSame('inbox@example.com', $contact->notificationRecipient());
    }

    public function testPasswordResetEmailUsesAdminConfiguredSmtp(): void
    {
        $this->saveSmtp();

        $this->withSession([])->post('/forgot-password', ['email' => $this->student['email']]);

        $archive = service('email')->archive;
        $this->assertNotEmpty($archive, 'Expected the reset email to use the admin-configured mail settings.');
        $this->assertStringContainsString($this->student['email'], implode(',', (array) $archive['recipients']));
        $this->assertStringContainsString('sender@example.com', (string) ($archive['headers']['From'] ?? ''));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param array<string, string> $overrides
     */
    private function saveSmtp(array $overrides = []): void
    {
        $this->actingAs($this->admin)->post('/admin/email', array_merge([
            'mail_protocol'        => 'smtp',
            'mail_from_email'      => 'sender@example.com',
            'mail_from_name'       => 'Pankh Support',
            'smtp_host'            => 'smtp.example.com',
            'smtp_port'            => '587',
            'smtp_encryption'      => 'tls',
            'smtp_username'        => 'mailer-user',
            'smtp_password'        => '',
            'contact_notify'       => '1',
            'contact_notify_email' => '',
            'contact_autoreply'    => '0',
        ], $overrides));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function enquiry(array $overrides = []): int
    {
        return (int) model(ContactMessageModel::class)->insert(array_merge([
            'name'                => 'Asha Rao',
            'email'               => 'asha@example.com',
            'subject'             => 'A question',
            'message'             => 'I have a question about a course.',
            'status'              => ContactMessageModel::STATUS_NEW,
            'notification_status' => ContactMessageModel::NOTIFY_SKIPPED,
        ], $overrides), true);
    }
}
