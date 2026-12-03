<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\UploadException;
use App\Libraries\Payments\RazorpayGateway;
use App\Libraries\UploadStorage;
use App\Services\SettingsService;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use Config\App;
use Config\Payments;
use Config\Services;
use Throwable;

class SettingsController extends BaseController
{
    public function index(): string
    {
        $storage = service('uploadStorage');
        $gateway = service('payments')->default();

        return $this->render('admin/settings/index', [
            'pageTitle'     => 'Settings',
            'pageSubtitle'  => 'General site info, branding, commerce, and learning defaults.',
            'activeNav'     => 'settings',
            'values'        => $this->settings->all(),
            'gatewayLabel'  => $gateway->label(),
            'gatewayState'  => $gateway->configurationStatus(),
            'webhookUrl'    => url_to('webhooks.receive', $gateway->name()),
            'webhookEvents' => $gateway->supportedWebhookEvents(),
            'envLocked'     => $this->envLockedFlags(),
            'dbSecrets' => [
                'key_secret'     => $this->settings->hasSecret('razorpay_key_secret'),
                'webhook_secret' => $this->settings->hasSecret('razorpay_webhook_secret'),
            ],
            'canEncrypt'   => $this->settings->canEncryptSecrets(),
            'logoUrl'      => site_asset_url($this->settings->siteLogo()),
            'faviconUrl'   => site_asset_url($this->settings->siteFavicon()),
            'logoMaxKb'    => $storage->logoMaxKb(),
            'faviconMaxKb' => $storage->faviconMaxKb(),
        ]);
    }

    public function update(): RedirectResponse
    {
        $formUrl   = url_to('admin.settings');
        $rawPost   = (array) $this->request->getPost();
        $saved     = $this->settings->all();
        $envLocked = $this->envLockedFlags();

        $post = [
            // General
            'site_name'     => $this->cleanText($rawPost['site_name'] ?? ''),
            'site_tagline'  => $this->cleanText($rawPost['site_tagline'] ?? ($saved['site_tagline'] ?? '')),
            'top_strip_enabled' => array_key_exists('top_strip_enabled', $rawPost)
                ? (($rawPost['top_strip_enabled'] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved['top_strip_enabled'] ?? '0'),
            'top_strip_fixed' => array_key_exists('top_strip_fixed', $rawPost)
                ? (($rawPost['top_strip_fixed'] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved['top_strip_fixed'] ?? '1'),
            'top_strip_text' => array_key_exists('top_strip_text', $rawPost)
                ? $this->cleanText($rawPost['top_strip_text'])
                : (string) ($saved['top_strip_text'] ?? ''),
            'site_url'      => array_key_exists('site_url', $rawPost) ? trim((string) $rawPost['site_url']) : (string) ($saved['site_url'] ?? ''),
            'support_email' => array_key_exists('support_email', $rawPost) ? trim((string) $rawPost['support_email']) : (string) ($saved['support_email'] ?? ''),
            'contact_phone' => array_key_exists('contact_phone', $rawPost) ? trim((string) $rawPost['contact_phone']) : (string) ($saved['contact_phone'] ?? ''),
            'whatsapp_number'  => array_key_exists('whatsapp_number', $rawPost) ? trim((string) $rawPost['whatsapp_number']) : (string) ($saved['whatsapp_number'] ?? ''),
            'whatsapp_message' => array_key_exists('whatsapp_message', $rawPost) ? $this->cleanText($rawPost['whatsapp_message']) : (string) ($saved['whatsapp_message'] ?? ''),

            // Branding & public pages
            'brand_color'     => strtolower(trim((string) ($rawPost['brand_color'] ?? ''))),
            'secondary_color' => array_key_exists('secondary_color', $rawPost)
                ? strtolower(trim((string) $rawPost['secondary_color']))
                : (string) ($saved['secondary_color'] ?? SettingsService::DEFAULT_SECONDARY_COLOR),
            'footer_text'   => array_key_exists('footer_text', $rawPost) ? $this->cleanText($rawPost['footer_text']) : (string) ($saved['footer_text'] ?? ''),
            'hero_title'    => array_key_exists('hero_title', $rawPost) ? $this->cleanText($rawPost['hero_title']) : (string) ($saved['hero_title'] ?? ''),
            'hero_subtitle' => array_key_exists('hero_subtitle', $rawPost) ? $this->cleanText($rawPost['hero_subtitle']) : (string) ($saved['hero_subtitle'] ?? ''),
            'about_content' => array_key_exists('about_content', $rawPost) ? $this->cleanText($rawPost['about_content']) : (string) ($saved['about_content'] ?? ''),

            // Commerce
            'checkout_mode'      => array_key_exists('checkout_mode', $rawPost) ? trim((string) $rawPost['checkout_mode']) : (string) ($saved['checkout_mode'] ?? SettingsService::CHECKOUT_MODE_GATEWAY),
            'header_cta_enabled' => array_key_exists('header_cta_enabled', $rawPost)
                ? (($rawPost['header_cta_enabled'] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved['header_cta_enabled'] ?? '0'),
            'header_cta_label'   => array_key_exists('header_cta_label', $rawPost) ? $this->cleanText($rawPost['header_cta_label']) : (string) ($saved['header_cta_label'] ?? ''),
            'header_cta_url'     => array_key_exists('header_cta_url', $rawPost) ? trim((string) $rawPost['header_cta_url']) : (string) ($saved['header_cta_url'] ?? ''),
            'header_cta_new_tab' => array_key_exists('header_cta_new_tab', $rawPost)
                ? (($rawPost['header_cta_new_tab'] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved['header_cta_new_tab'] ?? '0'),
            'default_currency'   => strtoupper(trim((string) ($rawPost['default_currency'] ?? ''))),
            'currency_symbol'  => array_key_exists('currency_symbol', $rawPost) ? trim((string) $rawPost['currency_symbol']) : (string) ($saved['currency_symbol'] ?? ''),
            'tax_display'      => array_key_exists('tax_display', $rawPost) ? trim((string) $rawPost['tax_display']) : (string) ($saved['tax_display'] ?? SettingsService::TAX_DISPLAY_NONE),
            'payment_gateway'  => array_key_exists('payment_gateway', $rawPost) ? strtolower(trim((string) $rawPost['payment_gateway'])) : (string) ($saved['payment_gateway'] ?? 'razorpay'),
            'razorpay_mode'    => (! $envLocked['razorpay_mode'] && array_key_exists('razorpay_mode', $rawPost))
                ? strtolower(trim((string) $rawPost['razorpay_mode']))
                : (string) ($saved['razorpay_mode'] ?? 'test'),
            'razorpay_key_id'  => (! $envLocked['razorpay_key_id'] && array_key_exists('razorpay_key_id', $rawPost))
                ? trim((string) $rawPost['razorpay_key_id'])
                : (string) ($saved['razorpay_key_id'] ?? ''),
            'razorpay_capture_authorized' => array_key_exists('razorpay_capture_authorized', $rawPost)
                ? (($rawPost['razorpay_capture_authorized'] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved['razorpay_capture_authorized'] ?? '1'),

            // Learning
            'default_course_access'     => array_key_exists('default_course_access', $rawPost) ? trim((string) $rawPost['default_course_access']) : (string) ($saved['default_course_access'] ?? 'free'),
            'student_login_enabled'     => array_key_exists('student_login_enabled', $rawPost)
                ? (($rawPost['student_login_enabled'] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved['student_login_enabled'] ?? '1'),
            'registration_enabled'      => ($rawPost['registration_enabled'] ?? '0') === '1' ? '1' : '0',
            'default_enrollment_status' => array_key_exists('default_enrollment_status', $rawPost) ? trim((string) $rawPost['default_enrollment_status']) : (string) ($saved['default_enrollment_status'] ?? 'active'),
        ];

        foreach (SettingsService::SOCIAL_NETWORKS as $network => $meta) {
            $key        = 'social_' . $network;
            $post[$key] = array_key_exists($key, $rawPost) ? trim((string) $rawPost[$key]) : (string) ($saved[$key] ?? '');
        }

        if ($post['brand_color'] === '') {
            $post['brand_color'] = SettingsService::DEFAULT_BRAND_COLOR;
        }

        if ($post['secondary_color'] === '') {
            $post['secondary_color'] = SettingsService::DEFAULT_SECONDARY_COLOR;
        }

        $keySecretInput     = $envLocked['razorpay_key_secret'] ? '' : trim((string) ($rawPost['razorpay_key_secret'] ?? ''));
        $webhookSecretInput = $envLocked['razorpay_webhook_secret'] ? '' : trim((string) ($rawPost['razorpay_webhook_secret'] ?? ''));
        $clearKeySecret     = ! $envLocked['razorpay_key_secret'] && ($rawPost['clear_razorpay_key_secret'] ?? '0') === '1';
        $clearWebhookSecret = ! $envLocked['razorpay_webhook_secret'] && ($rawPost['clear_razorpay_webhook_secret'] ?? '0') === '1';

        $gateways = implode(',', array_keys(config(Payments::class)->gateways));
        $rules    = [
            // General
            'site_name'     => ['label' => 'Website name', 'rules' => 'required|string|min_length[2]|max_length[100]'],
            'site_tagline'  => ['label' => 'Website tagline', 'rules' => 'permit_empty|string|max_length[150]'],
            'top_strip_enabled' => ['label' => 'Top strip', 'rules' => 'required|in_list[0,1]'],
            'top_strip_fixed'   => ['label' => 'Keep top strip fixed', 'rules' => 'required|in_list[0,1]'],
            'top_strip_text'    => ['label' => 'Top strip text', 'rules' => 'permit_empty|string|max_length[180]|regex_match[/^[^\n]*$/]'],
            'site_url'      => [
                'label'  => 'Website URL',
                'rules'  => 'permit_empty|max_length[255]|valid_url_strict[http,https]',
                'errors' => ['valid_url_strict' => 'Enter a valid http:// or https:// website URL.'],
            ],
            'support_email' => ['label' => 'Contact email', 'rules' => 'permit_empty|valid_email|max_length[191]'],
            'contact_phone' => [
                'label'  => 'Contact phone',
                'rules'  => 'permit_empty|max_length[30]|regex_match[/^[0-9+\-\s().]{5,30}$/]',
                'errors' => ['regex_match' => 'Use 5–30 characters: digits, spaces, +, -, or parentheses.'],
            ],
            'whatsapp_number' => [
                'label'  => 'WhatsApp number',
                'rules'  => 'permit_empty|max_length[30]|regex_match[/^\+?[0-9][0-9\s\-().]{6,28}$/]',
                'errors' => ['regex_match' => 'Enter the number with country code, e.g. +91 98765 43210.'],
            ],
            'whatsapp_message' => [
                'label' => 'WhatsApp greeting message',
                'rules' => 'permit_empty|string|max_length[300]',
            ],

            // Branding
            'brand_color' => [
                'label'  => 'Primary color',
                'rules'  => 'required|regex_match[/^#[0-9a-f]{6}$/]',
                'errors' => ['regex_match' => 'Use a hex color such as #002970.'],
            ],
            'secondary_color' => [
                'label'  => 'Secondary color',
                'rules'  => 'required|regex_match[/^#[0-9a-f]{6}$/]',
                'errors' => ['regex_match' => 'Use a hex color such as #002970.'],
            ],
            'footer_text'   => ['label' => 'Footer text', 'rules' => 'permit_empty|string|max_length[300]|regex_match[/^[^\n]*$/]'],
            'hero_title'    => ['label' => 'Homepage headline', 'rules' => 'permit_empty|string|max_length[120]|regex_match[/^[^\n]*$/]'],
            'hero_subtitle' => ['label' => 'Homepage introduction', 'rules' => 'permit_empty|string'],
            'about_content' => ['label' => 'About page text', 'rules' => 'permit_empty|string|max_length[5000]'],

            // Commerce
            'checkout_mode' => [
                'label' => 'Course selling mode',
                'rules' => 'required|in_list[' . implode(',', array_keys(SettingsService::CHECKOUT_MODE_OPTIONS)) . ']',
            ],
            'header_cta_enabled' => ['label' => 'Header CTA button', 'rules' => 'required|in_list[0,1]'],
            'header_cta_label'   => ['label' => 'Header CTA button label', 'rules' => 'permit_empty|string|max_length[40]|regex_match[/^[^\n]*$/]'],
            'header_cta_url'     => ['label' => 'Header CTA button link', 'rules' => 'permit_empty|string|max_length[255]'],
            'header_cta_new_tab' => ['label' => 'Open header CTA in new tab', 'rules' => 'required|in_list[0,1]'],
            'default_currency' => [
                'label'  => 'Currency',
                'rules'  => 'required|exact_length[3]|alpha',
                'errors' => ['exact_length' => 'Use a 3-letter ISO currency code, e.g. USD or INR.'],
            ],
            'currency_symbol' => [
                'label'  => 'Currency symbol',
                'rules'  => 'permit_empty|max_length[10]|regex_match[/^[^<>\r\n\t]+$/u]',
                'errors' => ['regex_match' => 'Enter a short symbol such as $, ₹, €, or £.'],
            ],
            'tax_display' => [
                'label' => 'Tax display',
                'rules' => 'required|in_list[' . implode(',', array_keys(SettingsService::TAX_DISPLAY_OPTIONS)) . ']',
            ],
            'payment_gateway' => [
                'label' => 'Payment gateway',
                'rules' => 'required|in_list[' . $gateways . ']',
            ],
            'razorpay_mode' => [
                'label' => 'Razorpay mode',
                'rules' => 'required|in_list[test,live]',
            ],
            'razorpay_key_id' => [
                'label'  => 'Razorpay Key ID',
                'rules'  => 'permit_empty|max_length[100]|regex_match[/^rzp_(test|live)_[A-Za-z0-9]+$/]',
                'errors' => ['regex_match' => 'Razorpay Key IDs start with rzp_test_ or rzp_live_.'],
            ],
            'razorpay_capture_authorized' => ['label' => 'Auto-capture authorized payments', 'rules' => 'required|in_list[0,1]'],

            // Learning
            'default_course_access' => [
                'label' => 'Default course access',
                'rules' => 'required|in_list[' . implode(',', array_keys(SettingsService::COURSE_ACCESS_OPTIONS)) . ']',
            ],
            'student_login_enabled' => ['label' => 'Student login & accounts', 'rules' => 'required|in_list[0,1]'],
            'registration_enabled'  => ['label' => 'Student registration', 'rules' => 'required|in_list[0,1]'],
            'default_enrollment_status' => [
                'label' => 'Default enrollment status',
                'rules' => 'required|in_list[' . implode(',', array_keys(SettingsService::ENROLLMENT_STATUS_OPTIONS)) . ']',
            ],
        ];

        foreach (SettingsService::SOCIAL_NETWORKS as $network => [$networkLabel]) {
            $rules['social_' . $network] = [
                'label'  => $networkLabel . ' link',
                'rules'  => 'permit_empty|max_length[255]|valid_url_strict[http,https]',
                'errors' => ['valid_url_strict' => 'Enter the full ' . $networkLabel . ' address starting with https://.'],
            ];
        }

        $storage = service('uploadStorage');
        $logo    = $this->submittedFile('site_logo');
        $favicon = $this->submittedFile('site_favicon');
        $errors  = [];

        if ($logo !== null && $logo->getError() !== UPLOAD_ERR_OK) {
            $errors['site_logo'] = UploadStorage::describeError($logo, 'logo', $storage->logoMaxKb());
        } elseif ($logo !== null) {
            $maxKb              = $storage->logoMaxKb();
            $rules['site_logo'] = [
                'label'  => 'Website logo',
                'rules'  => "is_image[site_logo]|mime_in[site_logo,image/jpeg,image/png,image/webp]|ext_in[site_logo,jpg,jpeg,png,webp]|max_size[site_logo,{$maxKb}]|max_dims[site_logo,2000,2000]",
                'errors' => [
                    'is_image' => 'The logo must be a JPG, PNG, or WebP image.',
                    'mime_in'  => 'The logo must be a JPG, PNG, or WebP image.',
                    'ext_in'   => 'The logo must be a JPG, PNG, or WebP image.',
                    'max_size' => 'The logo must be ' . UploadStorage::formatKb($maxKb) . ' or smaller.',
                    'max_dims' => 'The logo must be at most 2000×2000 pixels.',
                ],
            ];
        }

        if ($favicon !== null && $favicon->getError() !== UPLOAD_ERR_OK) {
            $errors['site_favicon'] = UploadStorage::describeError($favicon, 'favicon', $storage->faviconMaxKb());
        } elseif ($favicon !== null) {
            $maxKb                 = $storage->faviconMaxKb();
            $rules['site_favicon'] = [
                'label'  => 'Favicon',
                'rules'  => "is_image[site_favicon]|mime_in[site_favicon,image/jpeg,image/png,image/webp]|ext_in[site_favicon,jpg,jpeg,png,webp]|max_size[site_favicon,{$maxKb}]|max_dims[site_favicon,1024,1024]",
                'errors' => [
                    'is_image' => 'The favicon must be a PNG, JPG, or WebP image.',
                    'mime_in'  => 'The favicon must be a PNG, JPG, or WebP image.',
                    'ext_in'   => 'The favicon must be a PNG, JPG, or WebP image.',
                    'max_size' => 'The favicon must be ' . UploadStorage::formatKb($maxKb) . ' or smaller.',
                    'max_dims' => 'The favicon must be at most 1024×1024 pixels.',
                ],
            ];
        }

        if (! $this->validateData($post, $rules)) {
            $errors = array_merge($this->validator->getErrors(), $errors);
        }

        if (! isset($errors['whatsapp_number']) && $post['whatsapp_number'] !== '') {
            $digits = strlen(preg_replace('/\D+/', '', $post['whatsapp_number']) ?? '');

            if ($digits < 8 || $digits > 15) {
                $errors['whatsapp_number'] = 'WhatsApp number must have 8–15 digits including the country code.';
            }
        }

        if ($post['top_strip_enabled'] === '1' && ! isset($errors['top_strip_text']) && $post['top_strip_text'] === '') {
            $errors['top_strip_text'] = 'Enter the text to show in the top strip.';
        }

        if ($post['checkout_mode'] !== SettingsService::CHECKOUT_MODE_GATEWAY && $post['header_cta_enabled'] === '1') {
            if (! isset($errors['header_cta_label']) && $post['header_cta_label'] === '') {
                $errors['header_cta_label'] = 'Enter a label for the header call-to-action button.';
            }

            if (! isset($errors['header_cta_url']) && \App\Services\SiteNavigation::safeUrl($post['header_cta_url']) === null) {
                $errors['header_cta_url'] = 'Enter a full http(s):// address, a path such as /courses, a mailto: link, or a tel: link.';
            }
        } elseif (! isset($errors['header_cta_url']) && $post['header_cta_url'] !== '' && \App\Services\SiteNavigation::safeUrl($post['header_cta_url']) === null) {
            $errors['header_cta_url'] = 'Enter a full http(s):// address, a path such as /courses, a mailto: link, or a tel: link.';
        }

        if (! isset($errors['razorpay_key_id']) && ! isset($errors['razorpay_mode']) && $post['razorpay_key_id'] !== '') {
            $expectedPrefix = 'rzp_' . $post['razorpay_mode'] . '_';

            if (! str_starts_with($post['razorpay_key_id'], $expectedPrefix)) {
                $errors['razorpay_key_id'] = sprintf(
                    'This Key ID does not match %s mode (expected prefix %s).',
                    $post['razorpay_mode'],
                    $expectedPrefix
                );
            }
        }

        if (! $envLocked['razorpay_mode'] && ! isset($errors['razorpay_mode'])) {
            if ($post['razorpay_mode'] === 'live') {
                $effectiveBaseUrl = trim((string) config(App::class)->baseURL);
                if (! RazorpayGateway::isValidLiveUrl($effectiveBaseUrl)) {
                    $errors['razorpay_mode'] = 'Live mode requires a valid HTTPS production URL in app.baseURL.';
                } elseif (ENVIRONMENT === 'development' || (ENVIRONMENT === 'production' && defined('CI_DEBUG') && CI_DEBUG)) {
                    $errors['razorpay_mode'] = 'Live mode requires CI_ENVIRONMENT = production with debug mode disabled.';
                }
            }

            $previousMode = (string) ($saved['razorpay_mode'] ?? 'test');
            if ($post['razorpay_mode'] !== $previousMode) {
                if (! $envLocked['razorpay_key_secret']
                    && $this->settings->hasSecret('razorpay_key_secret')
                    && $keySecretInput === ''
                    && ! $clearKeySecret) {
                    $errors['razorpay_key_secret'] = 'Enter the Key Secret for the new mode or clear the previous mode\'s stored secret.';
                }

                if (! $envLocked['razorpay_webhook_secret']
                    && $this->settings->hasSecret('razorpay_webhook_secret')
                    && $webhookSecretInput === ''
                    && ! $clearWebhookSecret) {
                    $errors['razorpay_webhook_secret'] = 'Enter the Webhook Secret for the new mode or clear the previous mode\'s stored secret.';
                }
            }
        }

        if (mb_strlen($keySecretInput) > 200) {
            $errors['razorpay_key_secret'] = 'Razorpay Key Secret must be 200 characters or fewer.';
        }

        if (mb_strlen($webhookSecretInput) > 200) {
            $errors['razorpay_webhook_secret'] = 'Razorpay Webhook Secret must be 200 characters or fewer.';
        }

        if (($keySecretInput !== '' || $webhookSecretInput !== '') && ! $this->settings->canEncryptSecrets()) {
            $errors['razorpay_key_secret'] = 'Set encryption.key in .env before storing gateway secrets in the database.';
        }

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $validated = $this->validator->getValidated();
        unset($validated['site_logo'], $validated['site_favicon']);

        if ($envLocked['razorpay_mode']) {
            unset($validated['razorpay_mode']);
        }
        if ($envLocked['razorpay_key_id']) {
            unset($validated['razorpay_key_id']);
        }

        $oldLogo    = $this->settings->siteLogo();
        $oldFavicon = $this->settings->siteFavicon();
        $newLogo    = null;
        $newFavicon = null;
        $deleteOld  = [];

        try {
            if ($logo !== null) {
                $newLogo                = $storage->storeLogo($logo);
                $validated['site_logo'] = $newLogo;

                if ($oldLogo !== null) {
                    $deleteOld[] = $oldLogo;
                }
            } elseif (($rawPost['remove_site_logo'] ?? '0') === '1' && $oldLogo !== null) {
                $validated['site_logo'] = '';
                $deleteOld[]            = $oldLogo;
            }

            if ($favicon !== null) {
                $newFavicon                = $storage->storeFavicon($favicon);
                $validated['site_favicon'] = $newFavicon;

                if ($oldFavicon !== null) {
                    $deleteOld[] = $oldFavicon;
                }
            } elseif (($rawPost['remove_site_favicon'] ?? '0') === '1' && $oldFavicon !== null) {
                $validated['site_favicon'] = '';
                $deleteOld[]               = $oldFavicon;
            }
        } catch (UploadException $e) {
            if ($newLogo !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newLogo);
            }
            if ($newFavicon !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newFavicon);
            }

            return $this->redirectWithInput($formUrl, [], $e->getMessage());
        }

        $secrets = [];

        if ($keySecretInput !== '') {
            $secrets['razorpay_key_secret'] = $keySecretInput;
        } elseif ($clearKeySecret) {
            $secrets['razorpay_key_secret'] = '';
        }

        if ($webhookSecretInput !== '') {
            $secrets['razorpay_webhook_secret'] = $webhookSecretInput;
        } elseif ($clearWebhookSecret) {
            $secrets['razorpay_webhook_secret'] = '';
        }

        try {
            $this->settings->save($validated, null, $secrets);
        } catch (Throwable $e) {
            if ($newLogo !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newLogo);
            }
            if ($newFavicon !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newFavicon);
            }

            log_message('error', 'Saving settings failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'Settings could not be saved. Please try again.');
        }

        foreach ($deleteOld as $file) {
            $storage->delete(UploadStorage::SITE_BRANDING, $file);
        }

        Services::resetSingle('payments');
        Services::resetSingle('orders');

        return redirect()->to($formUrl)->with('success', 'Settings saved.');
    }

    private function cleanText(mixed $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
    }

    private function submittedFile(string $field): ?UploadedFile
    {
        $file = $this->request->getFile($field);

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $file;
    }

    /**
     * @return array<string, bool>
     */
    private function envLockedFlags(): array
    {
        return [
            'razorpay_mode'           => trim((string) env('RAZORPAY_MODE', '')) !== '',
            'razorpay_key_id'         => trim((string) env('RAZORPAY_KEY_ID', '')) !== '',
            'razorpay_key_secret'     => trim((string) env('RAZORPAY_KEY_SECRET', '')) !== '',
            'razorpay_webhook_secret' => trim((string) env('RAZORPAY_WEBHOOK_SECRET', '')) !== '',
        ];
    }
}
