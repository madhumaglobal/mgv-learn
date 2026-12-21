<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\VendorSupportException;
use App\Services\VendorSupportService;
use CodeIgniter\HTTP\RedirectResponse;
use Config\MGV;
use Throwable;

/**
 * Admin → Support: Madhuma Global tickets after portal account sign-in.
 */
class SupportController extends BaseController
{
    private const MAX_ATTEMPTS  = 8;
    private const DECAY_SECONDS = 900;

    public function index(): string|RedirectResponse
    {
        $account = service('vendorSupportAccount');
        $support = service('vendorSupport');
        $client  = service('vendorSupportClient');

        $apiReady = $client->portalApiReady();
        $signedIn = $apiReady && $account->isConnected();
        $page     = $this->supportPageData($signedIn);

        if (! $apiReady) {
            return $this->render('admin/support/portal', $page);
        }

        if (! $signedIn) {
            return $this->render('admin/support/login', $page);
        }

        $tickets = [];
        $loadError = null;

        try {
            $tickets = $account->tickets();
        } catch (VendorSupportException $e) {
            if ($e->isUnauthorized()) {
                return redirect()->to(url_to('admin.support'))->with('error', $e->getMessage());
            }
            $loadError = $e->getMessage();
        }

        return $this->render('admin/support/index', $page + [
            'account'   => $account->user() ?? ['id' => '', 'name' => 'Madhuma Global account', 'email' => null],
            'tickets'   => $tickets,
            'loadError' => $loadError,
            'support'   => $support,
        ]);
    }

    public function login(): RedirectResponse
    {
        $formUrl  = url_to('admin.support');
        $limiter  = service('rateLimiter');
        $limitKey = 'vendor-support-login:admin:' . (int) $this->auth->id();

        if ($limiter->tooManyAttempts($limitKey, self::MAX_ATTEMPTS)) {
            return $this->redirectWithInput($formUrl, [], 'Too many sign-in attempts. Please try again later.');
        }

        $raw  = (array) $this->request->getPost();
        $post = [
            'email'    => is_string($raw['email'] ?? null) ? strtolower(trim($raw['email'])) : '',
            'password' => is_string($raw['password'] ?? null) ? $raw['password'] : '',
        ];

        $rules = [
            'email'    => ['label' => 'Login email', 'rules' => 'required|valid_email|max_length[191]'],
            'password' => ['label' => 'Password', 'rules' => 'required|string|max_length[200]'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        $limiter->hit($limitKey, self::DECAY_SECONDS);

        try {
            service('vendorSupportAccount')->login($post['email'], $post['password']);
        } catch (VendorSupportException $e) {
            return $this->redirectWithInput($formUrl, [], $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Madhuma Global support login failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'Could not sign in to Madhuma Global. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'You are signed in with your Madhuma Global account.');
    }

    public function connect(): RedirectResponse
    {
        $url = service('vendorSupportAccount')->startConnect();

        return redirect()->to($url);
    }

    public function callback(): RedirectResponse
    {
        $code  = trim((string) $this->request->getGet('code'));
        $state = trim((string) $this->request->getGet('state'));

        if ($code === '' || $state === '') {
            return redirect()->to(url_to('admin.support'))
                ->with('error', 'Madhuma Global did not return a sign-in code. Please try again.');
        }

        try {
            service('vendorSupportAccount')->completeConnect($code, $state);
        } catch (VendorSupportException $e) {
            return redirect()->to(url_to('admin.support'))->with('error', $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Madhuma Global support connect failed: {message}', ['message' => $e->getMessage()]);

            return redirect()->to(url_to('admin.support'))
                ->with('error', 'Could not finish Madhuma Global sign-in. Please try again.');
        }

        return redirect()->to(url_to('admin.support'))
            ->with('success', 'You are signed in with your Madhuma Global account.');
    }

    public function logout(): RedirectResponse
    {
        service('vendorSupportAccount')->disconnect();

        return redirect()->to(url_to('admin.support'))
            ->with('success', 'You are signed out of your Madhuma Global account.');
    }

    public function newTicket(): string|RedirectResponse
    {
        $gate = $this->requireAccount();
        if ($gate !== null) {
            return $gate;
        }

        $service = trim((string) $this->request->getGet('service'));
        $found   = $service !== '' ? service('vendorSupport')->findService($service) : null;

        return $this->render('admin/support/new', [
            'pageTitle'      => 'New ticket',
            'pageSubtitle'   => 'Describe the issue or the service you want. Progress stays on this Support page.',
            'activeNav'      => 'support',
            'vendor'         => service('vendorSupport')->vendor(),
            'services'       => service('vendorSupport')->services(),
            'account'        => service('vendorSupportAccount')->user(),
            'prefillService' => $found['slug'] ?? '',
            'prefillType'    => $found !== null ? VendorSupportService::TYPE_SERVICE : VendorSupportService::TYPE_SUPPORT,
        ]);
    }

    public function create(): RedirectResponse
    {
        $gate = $this->requireAccount();
        if ($gate !== null) {
            return $gate;
        }

        $formUrl  = url_to('admin.support.new');
        $limiter  = service('rateLimiter');
        $limitKey = 'vendor-support-ticket:admin:' . (int) $this->auth->id();

        if ($limiter->tooManyAttempts($limitKey, 10)) {
            return $this->redirectWithInput($formUrl, [], 'You have created several tickets recently. Please try again later.');
        }

        $raw  = (array) $this->request->getPost();
        $text = static fn (string $key): string => is_string($raw[$key] ?? null) ? trim($raw[$key]) : '';

        $post = [
            'type'    => $text('type') !== '' ? $text('type') : VendorSupportService::TYPE_SUPPORT,
            'service' => $text('service'),
            'subject' => $text('subject'),
            'message' => $text('message'),
        ];

        $singleLine   = 'regex_match[/^[^\r\n]*$/]';
        $serviceSlugs = array_column(service('vendorSupport')->services(), 'slug');
        $rules        = [
            'type'    => ['label' => 'Request type', 'rules' => 'required|in_list[' . implode(',', VendorSupportService::TYPES) . ']'],
            'service' => ['label' => 'Service', 'rules' => 'permit_empty|in_list[' . implode(',', $serviceSlugs) . ']'],
            'subject' => ['label' => 'Subject', 'rules' => "required|string|min_length[4]|max_length[150]|{$singleLine}"],
            'message' => ['label' => 'Message', 'rules' => 'required|string|min_length[10]|max_length[5000]'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        $data = $this->validator->getValidated();
        $type = (string) $data['type'];
        $slug = (string) ($data['service'] ?? '');

        if ($type === VendorSupportService::TYPE_SUPPORT) {
            $slug = '';
        } elseif ($slug === '') {
            return $this->redirectWithInput($formUrl, ['service' => 'Choose the service you want to request.']);
        }

        $service = $slug !== '' ? service('vendorSupport')->findService($slug) : null;
        $site    = service('siteSettings');
        $mgv     = config(MGV::class);

        $limiter->hit($limitKey, 3600);

        try {
            $ticket = service('vendorSupportAccount')->createTicket([
                'subject'      => (string) $data['subject'],
                'body'         => (string) $data['message'],
                'category'     => $type === VendorSupportService::TYPE_SERVICE ? 'general' : 'technical',
                'product_code' => 'mgv-learn',
                'metadata'     => [
                    'site_name'    => (string) $site->get('site_name', $mgv->appName),
                    'site_url'     => $site->siteUrl(),
                    'lms_version'  => $mgv->version,
                    'request_type' => $type,
                    'service'      => $service['slug'] ?? null,
                    'service_name' => $service['name'] ?? null,
                ],
            ]);
        } catch (VendorSupportException $e) {
            if ($e->isUnauthorized()) {
                return redirect()->to(url_to('admin.support'))->with('error', $e->getMessage());
            }

            return $this->redirectWithInput($formUrl, [], $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Support ticket could not be created: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The ticket could not be created. Please try again.');
        }

        return redirect()->to(url_to('admin.support.ticket', $ticket['id']))
            ->with('success', 'Ticket ' . ($ticket['reference'] ?? '') . ' was created.');
    }

    public function show(string $ticketId): string|RedirectResponse
    {
        $gate = $this->requireAccount();
        if ($gate !== null) {
            return $gate;
        }

        try {
            $ticket = service('vendorSupportAccount')->ticket($ticketId);
        } catch (VendorSupportException $e) {
            return redirect()->to(url_to('admin.support'))->with('error', $e->getMessage());
        }

        $status = (string) ($ticket['status'] ?? 'open');

        return $this->render('admin/support/ticket', [
            'pageTitle'    => (string) ($ticket['subject'] ?? 'Ticket'),
            'pageSubtitle' => (string) ($ticket['reference'] ?? ''),
            'activeNav'    => 'support',
            'vendor'       => service('vendorSupport')->vendor(),
            'account'      => service('vendorSupportAccount')->user(),
            'ticket'       => $ticket,
            'statusLabel'  => service('vendorSupport')->statusLabel($status),
            'statusClass'  => service('vendorSupport')->statusClass($status),
            'canReply'     => $status !== 'closed',
        ]);
    }

    public function reply(string $ticketId): RedirectResponse
    {
        $gate = $this->requireAccount();
        if ($gate !== null) {
            return $gate;
        }

        $formUrl = url_to('admin.support.ticket', $ticketId);
        $raw     = (array) $this->request->getPost();
        $post    = [
            'message' => is_string($raw['message'] ?? null) ? trim($raw['message']) : '',
        ];

        if (! $this->validateData($post, [
            'message' => ['label' => 'Reply', 'rules' => 'required|string|min_length[2]|max_length[5000]'],
        ])) {
            return $this->redirectWithInput($formUrl);
        }

        try {
            service('vendorSupportAccount')->reply($ticketId, (string) $this->validator->getValidated()['message']);
        } catch (VendorSupportException $e) {
            if ($e->isUnauthorized()) {
                return redirect()->to(url_to('admin.support'))->with('error', $e->getMessage());
            }

            return $this->redirectWithInput($formUrl, [], $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Support ticket reply failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'The reply could not be sent. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Your reply was added to the ticket.');
    }

    /**
     * @return array<string, mixed>
     */
    private function supportPageData(bool $signedIn): array
    {
        $support = service('vendorSupport');

        return [
            'pageTitle'    => 'Support',
            'pageSubtitle' => $signedIn
                ? 'Request a service, create tickets, and follow their progress with your Madhuma Global account.'
                : 'Sign in with your Madhuma Global account to request a service, create tickets, and follow their progress.',
            'activeNav'    => 'support',
            'vendor'       => $support->vendor(),
            'plans'        => $support->planRequests(),
            'services'     => $support->services(),
            'isPro'        => service('productProLicense')->isPro(),
            'signedIn'     => $signedIn,
        ];
    }

    private function requireAccount(): ?RedirectResponse
    {
        if (! service('vendorSupportClient')->portalApiReady()) {
            return redirect()->to(url_to('admin.support'))
                ->with('error', 'Sign in with your Madhuma Global account to create tickets and see their progress.');
        }

        if (service('vendorSupportAccount')->isConnected()) {
            return null;
        }

        return redirect()->to(url_to('admin.support'))
            ->with('error', 'Sign in with your Madhuma Global account to create tickets and see their progress.');
    }
}
