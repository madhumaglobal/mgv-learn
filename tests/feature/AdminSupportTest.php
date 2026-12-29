<?php

use App\Exceptions\VendorSupportException;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\VendorSupportAccount;
use App\Services\VendorSupportClient;
use App\Services\VendorSupportService;
use Config\Services;
use Tests\Support\FeatureTestCase;

/**
 * Admin Support: Madhuma Global account tickets.
 *
 * @internal
 */
final class AdminSupportTest extends FeatureTestCase
{
    private array $admin;
    private array $student;
    private FakeVendorSupportClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->createUser(['name' => 'Site Admin', 'email' => 'admin@support.test', 'role' => UserModel::ROLE_ADMIN]);
        $this->student = $this->createUser(['name' => 'Test Student', 'email' => 'student@support.test']);

        $this->client = new FakeVendorSupportClient();
        Services::injectMock('vendorSupportClient', $this->client);
        Services::injectMock('vendorSupportAccount', new VendorSupportAccount($this->client));
    }

    public function testSupportAsksForASupportAccountBeforeTickets(): void
    {
        $page = $this->actingAs($this->admin)->get('/admin/support');

        $page->assertOK();
        $page->assertSee('Connect support account');
        $page->assertSee('Support account email');
        $page->assertSee('Different service requests');
        $page->assertSee('MGV Learn plans');
        $this->assertVendorLogoReplacesName($page->getBody());
        $page->assertDontSee('id="support-name"');
        $page->assertDontSee('Create ticket');
    }

    public function testSupportUsesThePortalWhenAccountApisAreUnavailable(): void
    {
        $this->client->portalApiReady = false;

        $page = $this->actingAs($this->admin)->get('/admin/support');

        $page->assertOK();
        $vendor = (new VendorSupportService())->vendor();

        $page->assertSee('Sign in to support');
        $page->assertSee('Open my tickets');
        $page->assertSee($vendor['portalLoginUrl']);
        $page->assertSee($vendor['portalTicketsUrl']);
        $this->assertVendorLogoReplacesName($page->getBody());
        $page->assertDontSee('Support account email');
        $page->assertDontSee('id="support-name"');
    }

    public function testCreatingATicketRequiresASupportAccount(): void
    {
        $this->actingAs($this->admin)->get('/admin/support/tickets/new')
            ->assertRedirectTo(url_to('admin.support'));

        $this->actingAs($this->admin)->post('/admin/support/tickets', [
            'type'    => 'support',
            'subject' => 'License question',
            'message' => 'How do I activate a premium App on this site?',
        ])->assertRedirectTo(url_to('admin.support'));

        $this->assertSame([], $this->client->created);
    }

    public function testAdminCanSignInAndSeeTicketProgress(): void
    {
        $this->client->tickets = [[
            'id'               => '01JTESTTICKET0000000000001',
            'reference'        => 'MG-TEST01',
            'subject'          => 'License question',
            'status'           => 'pending',
            'last_activity_at' => '2026-12-18 10:00:00',
        ]];

        $login = $this->actingAs($this->admin)->post('/admin/support/login', [
            'email'    => 'owner@example.com',
            'password' => 'PortalPass!123',
        ]);

        $login->assertRedirectTo(url_to('admin.support'));
        $login->assertSessionHas('success');
        $this->assertSame('owner@example.com', $this->client->lastLoginEmail);

        $page = $this->asSignedInAdmin()->get('/admin/support');

        $page->assertOK();
        $page->assertSee('License question');
        $page->assertSee('MG-TEST01');
        $page->assertSee('In progress');
        $page->assertSee('New ticket');
        $page->assertSee('Different service requests');
        $page->assertSee('MGV Learn plans');
        $this->assertVendorLogoReplacesName($page->getBody());
    }

    public function testAdminCanCreateATicketAfterSignIn(): void
    {
        $result = $this->asSignedInAdmin()->post('/admin/support/tickets', [
                'type'    => 'support',
                'subject' => 'License question',
                'message' => 'How do I activate a premium App on this site?',
            ]);

        $result->assertRedirectTo(url_to('admin.support.ticket', '01JTESTTICKET0000000000001'));
        $result->assertSessionHas('success');
        $this->assertCount(1, $this->client->created);
        $this->assertSame('License question', $this->client->created[0]['subject']);
        $this->assertSame('mgv-learn', $this->client->created[0]['product_code']);
    }

    public function testServiceRequestRequiresAChosenService(): void
    {
        $this->asSignedInAdmin()->post('/admin/support/tickets', [
                'type'    => 'service',
                'service' => '',
                'subject' => 'Custom App quote',
                'message' => 'Please quote a custom certificates App for this LMS.',
            ])->assertRedirectTo(url_to('admin.support.new'));

        $this->assertArrayHasKey('service', session('_ci_validation_errors') ?? []);
        $this->assertSame([], $this->client->created);
    }

    public function testRequestingAServicePrefillsTheTicketForm(): void
    {
        $page = $this->asSignedInAdmin()->get('/admin/support/tickets/new?service=custom-themes');

        $page->assertOK();
        $body = $page->getBody();
        $this->assertVendorLogoReplacesName($body);
        $this->assertMatchesRegularExpression('/id="type-service"[^>]*checked/', $body);
        $this->assertMatchesRegularExpression('/value="custom-themes"[^>]*selected/', $body);
    }

    public function testAdminCanOpenATicketAndReply(): void
    {
        $page = $this->asSignedInAdmin()->get('/admin/support/tickets/01JTESTTICKET0000000000001');

        $page->assertOK();
        $page->assertSee('License question');
        $page->assertSee('Progress');
        $page->assertSee('How do I activate a premium App on this site?');
        $page->assertSee('Send reply');

        $reply = $this->asSignedInAdmin()->post('/admin/support/tickets/01JTESTTICKET0000000000001/reply', [
                'message' => 'The license key is on the order email.',
            ]);

        $reply->assertRedirectTo(url_to('admin.support.ticket', '01JTESTTICKET0000000000001'));
        $reply->assertSessionHas('success');
        $this->assertSame('The license key is on the order email.', $this->client->lastReply);
    }

    public function testInvalidLoginIsRejected(): void
    {
        $this->client->loginFails = true;

        $this->actingAs($this->admin)->post('/admin/support/login', [
            'email'    => 'owner@example.com',
            'password' => 'wrong-password',
        ])->assertRedirectTo(url_to('admin.support'));

        $this->actingAs($this->admin)->get('/admin/support')->assertSee('Connect support account');
    }

    public function testConnectCallbackSignsTheAdminIn(): void
    {
        $start = $this->actingAs($this->admin)->post('/admin/support/connect');
        $start->assertRedirect();
        $location = $start->getRedirectUrl();
        $this->assertStringContainsString('/central/connect?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertNotEmpty($query['state'] ?? null);
        $this->assertStringContainsString('/admin/support/callback', (string) ($query['return'] ?? ''));

        $callback = $this->withSession([
            AuthService::SESSION_USER_ID        => (int) $this->admin['id'],
            VendorSupportAccount::SESSION_STATE => (string) $query['state'],
        ])->get('/admin/support/callback?code=connect-code&state=' . rawurlencode((string) $query['state']));

        $callback->assertRedirectTo(url_to('admin.support'));
        $callback->assertSessionHas('success');
        $this->assertSame('connect-code', $this->client->lastConnectCode);
    }

    public function testStudentsCannotOpenSupport(): void
    {
        $this->actingAs($this->student)->get('/admin/support')->assertRedirectTo(url_to('student.dashboard'));
        $this->actingAs($this->student)->post('/admin/support/login', [
            'email'    => 'student@support.test',
            'password' => 'Password123',
        ])->assertRedirectTo(url_to('student.dashboard'));
        $this->actingAs($this->student)->post('/admin/support/tickets', [
            'type'    => 'support',
            'subject' => 'Should fail',
            'message' => 'I should not be able to create this ticket.',
        ])->assertRedirectTo(url_to('student.dashboard'));
    }

    public function testStaffRepliesWithoutAnAuthorShowTheVendorLogo(): void
    {
        $this->client->extraMessages = [[
            'id'          => '01JMSG2',
            'body'        => 'We are checking this for you.',
            'author_type' => 'staff',
            'created_at'  => '2026-12-18 11:00:00',
        ]];

        $page = $this->asSignedInAdmin()->get('/admin/support/tickets/01JTESTTICKET0000000000001');

        $page->assertOK();
        $page->assertSee('Portal Owner');
        $page->assertSee('We are checking this for you.');
        $this->assertVendorLogoReplacesName($page->getBody());
    }

    private function assertVendorLogoReplacesName(string $body): void
    {
        $vendorUrl = (new VendorSupportService())->vendor()['url'];

        $this->assertStringContainsString('<a href="' . $vendorUrl . '" target="_blank" rel="noopener noreferrer" aria-label="MG website" data-vendor-logo', $body);
        $this->assertStringContainsString('assets/brand/mg-favicon.png', $body);
        $this->assertStringNotContainsString('Madhuma Global', $body);
    }

    private function asSignedInAdmin(): static
    {
        return $this->withSession([
            AuthService::SESSION_USER_ID        => (int) $this->admin['id'],
            VendorSupportAccount::SESSION_TOKEN => 'mgp_test_token',
            VendorSupportAccount::SESSION_USER  => [
                'id'    => '01JUSER',
                'name'  => 'Portal Owner',
                'email' => 'owner@example.com',
            ],
        ]);
    }
}

final class FakeVendorSupportClient extends VendorSupportClient
{
    public bool $portalApiReady = true;
    public bool $loginFails = false;
    public ?string $lastLoginEmail = null;
    public ?string $lastConnectCode = null;
    public ?string $lastReply = null;

    /** @var list<array<string, mixed>> */
    public array $tickets = [];

    /** @var list<array<string, mixed>> */
    public array $created = [];

    /** @var list<array<string, mixed>> */
    public array $extraMessages = [];

    public function portalApiReady(): bool
    {
        return $this->portalApiReady;
    }

    public function login(string $email, string $password, string $deviceName = 'MGV Learn'): array
    {
        $this->lastLoginEmail = $email;

        if ($this->loginFails) {
            throw new VendorSupportException('These credentials do not match a verified support account email.', 401);
        }

        return [
            'token' => 'mgp_test_token',
            'user'  => [
                'id'    => '01JUSER',
                'name'  => 'Portal Owner',
                'email' => $email,
            ],
        ];
    }

    public function exchangeConnectCode(string $code, string $deviceName = 'MGV Learn'): array
    {
        $this->lastConnectCode = $code;

        return [
            'token' => 'mgp_test_token',
            'user'  => [
                'id'    => '01JUSER',
                'name'  => 'Portal Owner',
                'email' => 'owner@example.com',
            ],
        ];
    }

    public function logout(string $token): void
    {
    }

    public function tickets(string $token): array
    {
        return $this->tickets;
    }

    public function ticket(string $token, string $ticketId): array
    {
        return [
            'id'        => $ticketId,
            'reference' => 'MG-TEST01',
            'subject'   => 'License question',
            'status'    => 'open',
            'body'      => 'How do I activate a premium App on this site?',
            'messages'  => array_merge([[
                'id'          => '01JMSG',
                'body'        => 'How do I activate a premium App on this site?',
                'author_type' => 'central_user',
                'author_name' => 'Portal Owner',
                'created_at'  => '2026-12-18 10:00:00',
            ]], $this->extraMessages),
        ];
    }

    public function createTicket(string $token, array $data): array
    {
        $this->created[] = $data;

        return [
            'id'        => '01JTESTTICKET0000000000001',
            'reference' => 'MG-TEST01',
            'subject'   => $data['subject'] ?? '',
            'status'    => 'open',
        ];
    }

    public function reply(string $token, string $ticketId, string $body): array
    {
        $this->lastReply = $body;

        return $this->ticket($token, $ticketId);
    }

    public function connectUrl(string $returnUrl, string $state, string $siteName): string
    {
        return 'https://madhumaglobal.com/central/connect?' . http_build_query([
            'return' => $returnUrl,
            'state'  => $state,
            'site'   => $siteName,
        ]);
    }
}
