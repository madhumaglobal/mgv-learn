<?php

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\SettingsService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Pankh;
use Psr\Log\LoggerInterface;

/**
 * BaseController provides shared helpers, configuration, and view rendering
 * conventions for all Pankh LMS controllers.
 *
 * For security, declare any new helper methods as protected or private.
 */
abstract class BaseController extends Controller
{
    /**
     * Fields that must never be flashed back into the session as old input.
     */
    private const SENSITIVE_INPUT = [
        'password',
        'password_confirm',
        'current_password',
        'login_password',
        'email_password',
        'smtp_password',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
    ];

    /**
     * Helpers loaded automatically for all child controllers.
     *
     * @var list<string>
     */
    protected $helpers = ['url', 'form', 'pankh'];

    protected Pankh $pankh;

    protected AuthService $auth;

    protected SettingsService $settings;

    /**
     * @param CLIRequest|IncomingRequest $request
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->pankh    = config(Pankh::class);
        $this->auth     = service('auth');
        $this->settings = service('siteSettings');
    }

    /**
     * Render a view with shared Pankh LMS layout context.
     *
     * @param array<string, mixed> $data
     */
    protected function render(string $view, array $data = []): string
    {
        $uri = $this->request instanceof IncomingRequest
            ? trim($this->request->getUri()->getPath(), '/')
            : '';

        $defaults = [
            'appName'             => (string) $this->settings->get('site_name', $this->pankh->appName),
            'appTagline'          => (string) $this->settings->get('site_tagline', $this->pankh->tagline),
            'appVersion'          => $this->pankh->version,
            'siteUrl'             => $this->settings->siteUrl(),
            'siteLogoUrl'         => site_asset_url($this->settings->siteLogo()),
            'siteFaviconUrl'      => site_asset_url($this->settings->siteFavicon()),
            'contactPhone'        => $this->settings->contactPhone(),
            'footerSupportEmail'  => trim((string) $this->settings->get('support_email', '')),
            'whatsappUrl'         => $this->settings->whatsappUrl(),
            'socialLinks'         => $this->settings->socialLinks(),
            'footerText'          => $this->settings->footerText(),
            'currentPath'         => $uri,
            'currentUser'         => $this->auth->user(),
            'studentLoginEnabled' => $this->settings->studentLoginEnabled(),
            'registrationEnabled' => $this->settings->registrationEnabled(),
            'checkoutMode'        => $this->settings->checkoutMode(),
            'headerCta'           => $this->settings->headerCta(),
            'topStripText'        => $this->settings->topStripText(),
            'topStripFixed'       => $this->settings->topStripFixed(),
            'defaultCurrency'     => (string) $this->settings->get('default_currency', 'USD'),
            'taxDisplayNote'      => $this->settings->taxDisplayNote(),
            'brandColor'          => $this->settings->brandColor(),
            'secondaryColor'      => $this->settings->secondaryColor(),
        ];

        return view($view, array_merge($defaults, $data));
    }

    /**
     * Streams a stored file for inline display (or as a download) with a fixed content type.
     * Callers must resolve `$path` through UploadStorage::path().
     */
    protected function inlineFile(string $path, string $downloadName, string $contentType, string $cacheControl, bool $asAttachment = false): DownloadResponse
    {
        $response = $this->response->download($path, null);
        $response->setFileName($downloadName);

        if (! $asAttachment) {
            $response->inline();
        }

        $response->setContentType($contentType, '');
        $response->setHeader('X-Content-Type-Options', 'nosniff');
        $response->removeHeader('Cache-Control');
        $response->setHeader('Cache-Control', $cacheControl);

        if (str_starts_with($contentType, 'image/')) {
            $response->setHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        }

        return $response;
    }

    /**
     * Redirect to a form route with validation errors and old input, excluding secrets.
     *
     * @param string                $url    Absolute URL of the form page
     * @param array<string, string> $errors Errors to show; defaults to the current validator's errors
     */
    protected function redirectWithInput(string $url, array $errors = [], ?string $message = null): RedirectResponse
    {
        $input = $this->request instanceof IncomingRequest ? (array) $this->request->getPost() : [];

        foreach (self::SENSITIVE_INPUT as $field) {
            unset($input[$field]);
        }

        if ($errors === [] && $this->validator !== null) {
            $errors = $this->validator->getErrors();
        }

        $session = session();
        $session->setFlashdata('_ci_old_input', ['get' => [], 'post' => $input]);

        if ($errors !== []) {
            $session->setFlashdata('_ci_validation_errors', $errors);
        }

        $redirect = redirect()->to($url);

        if ($message !== null) {
            $redirect->with('error', $message);
        }

        return $redirect;
    }
}
