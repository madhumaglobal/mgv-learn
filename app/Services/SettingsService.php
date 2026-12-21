<?php

namespace App\Services;

use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\SettingModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Encryption;
use Config\MGV;
use Config\Payments;
use Config\Services;
use RuntimeException;

/**
 * Read-through access to the `settings` table with config-based defaults.
 *
 * Values are loaded once per request. If the database is unavailable
 * (e.g. before installation), defaults are returned so public pages still render.
 *
 * Sensitive gateway credentials (SENSITIVE_KEYS) are stored encrypted in the
 * database, stripped from all() / get(), and only decrypted on the server via
 * secret().
 */
class SettingsService
{
    public const DEFAULT_BRAND_COLOR     = '#002970';
    public const DEFAULT_SECONDARY_COLOR = '#002970';

    /** Homepage hero counter boxes. Slots 1–3 ship with copy; 4–8 start empty. */
    public const HERO_TRUST_MAX = 8;

    /**
     * Social profiles the admin can link in the site footer: setting suffix => [label, Bootstrap icon, example URL].
     * WhatsApp is not listed here; it is built from the WhatsApp number setting.
     */
    public const SOCIAL_NETWORKS = [
        'facebook'  => ['Facebook', 'bi-facebook', 'https://facebook.com/yourpage'],
        'instagram' => ['Instagram', 'bi-instagram', 'https://instagram.com/yourhandle'],
        'x'         => ['X (Twitter)', 'bi-twitter-x', 'https://x.com/yourhandle'],
        'youtube'   => ['YouTube', 'bi-youtube', 'https://youtube.com/@yourchannel'],
        'linkedin'  => ['LinkedIn', 'bi-linkedin', 'https://linkedin.com/company/yourcompany'],
        'telegram'  => ['Telegram', 'bi-telegram', 'https://t.me/yourchannel'],
        'threads'   => ['Threads', 'bi-threads', 'https://threads.net/@yourhandle'],
        'tiktok'    => ['TikTok', 'bi-tiktok', 'https://tiktok.com/@yourhandle'],
        'pinterest' => ['Pinterest', 'bi-pinterest', 'https://pinterest.com/yourprofile'],
        'snapchat'  => ['Snapchat', 'bi-snapchat', 'https://snapchat.com/add/yourhandle'],
        'discord'   => ['Discord', 'bi-discord', 'https://discord.gg/yourinvite'],
        'reddit'    => ['Reddit', 'bi-reddit', 'https://reddit.com/r/yourcommunity'],
        'github'    => ['GitHub', 'bi-github', 'https://github.com/yourorg'],
    ];

    public const TAX_DISPLAY_NONE      = 'none';
    public const TAX_DISPLAY_INCLUSIVE = 'inclusive';
    public const TAX_DISPLAY_EXCLUSIVE = 'exclusive';

    public const TAX_DISPLAY_OPTIONS = [
        self::TAX_DISPLAY_NONE      => 'Do not display a tax note',
        self::TAX_DISPLAY_INCLUSIVE => 'Prices include applicable taxes',
        self::TAX_DISPLAY_EXCLUSIVE => 'Prices exclude applicable taxes',
    ];

    public const COURSE_ACCESS_OPTIONS = [
        CourseModel::ACCESS_FREE     => 'Free',
        CourseModel::ACCESS_PAID     => 'Paid',
        CourseModel::ACCESS_EXTERNAL => 'External / Affiliate link',
    ];

    public const CHECKOUT_MODE_GATEWAY  = 'gateway';
    public const CHECKOUT_MODE_EXTERNAL = 'external_link';
    public const CHECKOUT_MODE_BOTH     = 'both';

    public const CHECKOUT_MODE_OPTIONS = [
        self::CHECKOUT_MODE_GATEWAY  => 'Built-in payment gateway',
        self::CHECKOUT_MODE_EXTERNAL => 'External payment / affiliate links',
        self::CHECKOUT_MODE_BOTH     => 'Both (choose per course)',
    ];

    public const ENROLLMENT_STATUS_OPTIONS = [
        EnrollmentModel::STATUS_ACTIVE    => 'Active (immediate access)',
        EnrollmentModel::STATUS_SUSPENDED => 'Suspended (requires admin approval)',
    ];

    /**
     * Keys that hold secret credentials. Stored encrypted with an `enc:` prefix,
     * omitted from all()/get(), and never exposed to views or frontend HTML.
     */
    public const SENSITIVE_KEYS = [
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'smtp_password',
        'pro_license_key',
    ];

    private const ENCRYPTED_PREFIX = 'enc:';

    private SettingModel $model;

    /**
     * Raw database key-value map loaded once per request.
     *
     * @var array<string, string|null>|null
     */
    private ?array $raw = null;

    /**
     * Public (non-secret) settings merged with defaults.
     *
     * @var array<string, string|null>|null
     */
    private ?array $values = null;

    public function __construct(?SettingModel $model = null)
    {
        $this->model = $model ?? model(SettingModel::class);
    }

    /**
     * Non-secret default settings used whenever a setting is not configured.
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        $config = config(MGV::class);

        $social = [];

        foreach (array_keys(self::SOCIAL_NETWORKS) as $network) {
            $social['social_' . $network] = '';
        }

        return $social + [
            // General
            'site_name'                 => $config->appName,
            'site_tagline'              => $config->tagline,
            'top_strip_enabled'         => '0',
            'top_strip_fixed'           => '1',
            'top_strip_text'            => '',
            'site_logo'                 => '',
            'site_favicon'              => '',
            'site_url'                  => '',
            'support_email'             => $config->supportEmail,
            'contact_phone'             => '',
            'whatsapp_number'           => '',
            'whatsapp_message'          => '',

            // Outgoing email (used when no email.* settings exist in .env)
            'mail_protocol'             => 'smtp',
            'mail_from_email'           => '',
            'mail_from_name'            => '',
            'smtp_host'                 => '',
            'smtp_port'                 => '587',
            'smtp_username'             => '',
            'smtp_encryption'           => 'tls',

            // Contact form
            'contact_notify'            => '1',
            'contact_notify_email'      => '',
            'contact_autoreply'         => '0',

            // Branding & public pages
            'active_theme'              => 'default',
            'brand_color'               => self::DEFAULT_BRAND_COLOR,
            'secondary_color'           => self::DEFAULT_SECONDARY_COLOR,
            'footer_text'               => '',
            'hero_title'                => '',
            'hero_subtitle'             => 'Practical, self-paced courses. Preview free lessons, enroll to unlock the full curriculum, and pick up right where you left off.',
            'about_content'             => "Our courses are practical and self-paced. Each one is organized into sections of short lessons — text, video, and downloadable PDFs — so you can learn in focused sessions.\n\n"
                . "Preview free lessons before you enroll, track your progress lesson by lesson, and continue from your last lesson whenever you come back.",

            // Homepage sections & content
            'home_hero_eyebrow'         => 'Online learning platform',
            'home_hero_cta_label'       => 'Browse courses',
            'home_hero_cta_url'         => '/courses',
            'home_hero_trust_1'         => 'Free lesson previews',
            'home_hero_trust_1_value'   => '100%',
            'home_hero_trust_2'         => 'Learn at your own pace',
            'home_hero_trust_2_value'   => '24/7',
            'home_hero_trust_3'         => 'Progress tracking',
            'home_hero_trust_3_value'   => '100%',
            'home_hero_trust_4'         => '',
            'home_hero_trust_4_value'   => '',
            'home_hero_trust_5'         => '',
            'home_hero_trust_5_value'   => '',
            'home_hero_trust_6'         => '',
            'home_hero_trust_6_value'   => '',
            'home_hero_trust_7'         => '',
            'home_hero_trust_7_value'   => '',
            'home_hero_trust_8'         => '',
            'home_hero_trust_8_value'   => '',
            'home_hero_trust_note'      => 'Preview a lesson before you enroll, study on your own schedule, and see exactly how far you have come.',
            'home_hero_show_course'     => '1',
            'home_hero_showcase_label'  => 'Start here',
            'home_hero_panel_1_title'   => 'Structured courses',
            'home_hero_panel_1_text'    => 'Sections of short text, video, and PDF lessons.',
            'home_hero_panel_2_title'   => 'Track your progress',
            'home_hero_panel_2_text'    => 'Mark lessons complete and see how far you have come.',
            'home_hero_panel_3_title'   => 'Pick up where you left off',
            'home_hero_panel_3_text'    => 'Return to your last lesson in one click.',

            'home_show_stats'           => '1',
            'home_stat_3_text'          => 'Free previews',
            'home_stat_4_text'          => 'Learn on any device',

            'home_show_featured'        => '1',
            'home_featured_eyebrow'     => 'Hand-picked',
            'home_featured_title'       => 'Featured courses',
            'home_featured_subtitle'    => 'Hand-picked courses to start with.',
            'home_featured_button'      => 'View all courses',

            'home_show_recent'          => '0',
            'home_recent_eyebrow'       => 'New',
            'home_recent_title'         => 'Recently published',
            'home_recent_subtitle'      => 'The newest courses in the catalog.',
            'home_recent_button'        => 'View all courses',

            'home_empty_title'          => 'New courses are on the way',
            'home_empty_text'           => 'No courses have been published yet. Check back soon.',

            'home_show_why'             => '1',
            'home_why_eyebrow'          => 'Why learn here',
            'home_why_title'            => 'Everything you need to learn with confidence',
            'home_why_subtitle'         => 'A focused learning experience, from first preview to final lesson.',
            'home_why_1_title'          => 'Structured curriculum',
            'home_why_1_text'           => 'Courses are organised into sections of short text, video, and PDF lessons.',
            'home_why_2_title'          => 'Try before you enroll',
            'home_why_2_text'           => 'Open free preview lessons to see the teaching style before you commit.',
            'home_why_3_title'          => 'Track your progress',
            'home_why_3_text'           => 'Mark lessons complete and see how far you have come in every course.',
            'home_why_4_title'          => 'Resume anytime',
            'home_why_4_text'           => 'Return to your last lesson in one click, on any device.',

            'home_show_how'             => '1',
            'home_how_eyebrow'          => 'Getting started',
            'home_how_title'            => 'How it works',
            'home_how_1_title'          => 'Find a course',
            'home_how_1_text'           => 'Browse the catalog and open any free preview lesson.',
            'home_how_2_title'          => 'Enroll',
            'home_how_2_text'           => 'Join free courses instantly with a student account.',
            'home_how_3_title'          => 'Learn at your pace',
            'home_how_3_text'           => 'Mark lessons complete and continue where you left off.',

            'home_show_cta'             => '1',
            'home_show_testimonials'    => '1',
            'home_cta_title'            => 'Ready to start learning?',
            'home_cta_text'             => 'Explore the catalog and preview a lesson today.',
            'home_cta_button_label'     => 'Explore courses',
            'home_cta_button_url'       => '/courses',
            'home_cta_secondary_label'  => 'Sign up free',
            'home_cta_secondary_url'    => '',

            // About page sections & content
            'about_hero_eyebrow'        => 'About us',
            'about_hero_title'          => '',
            'about_hero_subtitle'       => '',
            'about_story_title'         => 'Our story',
            'about_story_image'         => '',
            'about_primary_cta_label'   => 'Browse courses',
            'about_primary_cta_url'     => '/courses',
            'about_secondary_cta_label' => 'Contact us',
            'about_secondary_cta_url'   => '/contact',
            'about_show_sidebar'        => '1',
            'about_sidebar_title'       => 'How learning works here',
            'about_highlight_1_title'   => 'Try before you enroll',
            'about_highlight_1_text'    => 'Lessons marked as free previews are open to everyone.',
            'about_highlight_2_title'   => 'Track every lesson',
            'about_highlight_2_text'    => 'Mark lessons complete and watch your course progress grow.',
            'about_highlight_3_title'   => 'Continue any time',
            'about_highlight_3_text'    => 'Your dashboard takes you back to your last lesson.',
            'about_show_stats'          => '1',

            'about_show_mission'        => '1',
            'about_mission_eyebrow'     => 'Purpose',
            'about_mission_title'       => 'Built to make practical learning accessible',
            'about_mission_card_title'  => 'Our mission',
            'about_mission_card_text'   => 'Deliver clear, actionable courses that help learners build real-world skills without unnecessary fluff.',
            'about_vision_card_title'   => 'Our vision',
            'about_vision_card_text'    => 'A learning space where anyone can pick up practical knowledge at their own pace, from anywhere.',

            'about_show_values'         => '1',
            'about_values_eyebrow'      => 'Our principles',
            'about_values_title'        => 'What guides everything we build',
            'about_values_subtitle'     => 'Simple standards we hold every course and lesson to.',
            'about_value_1_title'       => 'Clarity over complexity',
            'about_value_1_text'        => 'Every concept is broken into focused, digestible lessons you can finish in one sitting.',
            'about_value_2_title'       => 'Practical outcomes',
            'about_value_2_text'        => 'Real examples, downloadable resources, and skills you can apply right away.',
            'about_value_3_title'       => 'Learn on your schedule',
            'about_value_3_text'        => 'Self-paced structure designed for busy professionals and lifelong learners.',
            'about_value_4_title'       => 'Transparent quality',
            'about_value_4_text'        => 'Honest course outlines and previews so you always know what you are getting.',

            'about_show_cta'            => '1',
            'about_show_testimonials'   => '1',
            'about_cta_title'           => 'Ready to start learning?',
            'about_cta_text'            => 'Explore our courses or reach out if you have any questions.',
            'about_cta_button_label'    => 'Browse courses',
            'about_cta_button_url'      => '/courses',
            'about_cta_secondary_label' => 'Contact us',
            'about_cta_secondary_url'   => '/contact',

            // Contact page sections & content
            'contact_hero_title'        => 'Contact us',
            'contact_hero_subtitle'     => 'Questions about a course, access, or your account? Get in touch.',
            'contact_submit_label'      => 'Send message',
            'contact_show_sidebar'      => '1',
            'contact_show_testimonials' => '1',
            'courses_show_testimonials' => '1',
            'testimonials_eyebrow'      => 'Learner stories',
            'testimonials_heading'      => 'What our learners say',
            'testimonials_subtitle'     => 'Real feedback and outcomes from people learning with us.',
            'testimonials_load_mode'    => 'button',
            'contact_sidebar_title'     => 'Before you write',
            'contact_tip_1'             => 'Every course page lists its full curriculum and any free preview lessons.',
            'contact_tip_2'             => 'Asking about a paid course? Include the email of your student account so we can enroll you.',
            'contact_tip_3'             => 'Forgot your password? Use the password reset link on the sign-in page.',
            'contact_email_prefix'      => 'Prefer email? Write to',
            'contact_phone_label'       => 'Phone:',

            // Commerce
            'checkout_mode'               => self::CHECKOUT_MODE_GATEWAY,
            'header_cta_enabled'          => '0',
            'header_cta_label'            => '',
            'header_cta_url'              => '',
            'header_cta_new_tab'          => '0',
            'default_currency'            => 'USD',
            'currency_symbol'             => '',
            'tax_display'                 => self::TAX_DISPLAY_NONE,
            'payment_gateway'             => 'razorpay',
            'razorpay_mode'               => 'test',
            'razorpay_key_id'             => '',
            'razorpay_capture_authorized' => '1',

            // Learning
            'default_course_access'     => CourseModel::ACCESS_FREE,
            'student_login_enabled'     => '1',
            'registration_enabled'      => '1',
            'default_enrollment_status' => EnrollmentModel::STATUS_ACTIVE,
        ];
    }

    /**
     * The configured primary brand color as #rrggbb, or the default when unset or invalid.
     */
    public function brandColor(): string
    {
        $color = strtolower(trim((string) $this->get('brand_color')));

        return preg_match('/^#[0-9a-f]{6}$/', $color) === 1 ? $color : self::DEFAULT_BRAND_COLOR;
    }

    /**
     * The configured secondary brand color as #rrggbb, or the default when unset or invalid.
     */
    public function secondaryColor(): string
    {
        $color = strtolower(trim((string) $this->get('secondary_color')));

        return preg_match('/^#[0-9a-f]{6}$/', $color) === 1 ? $color : self::DEFAULT_SECONDARY_COLOR;
    }

    public function siteLogo(): ?string
    {
        $file = trim((string) $this->get('site_logo'));

        return $file !== '' ? $file : null;
    }

    public function siteFavicon(): ?string
    {
        $file = trim((string) $this->get('site_favicon'));

        return $file !== '' ? $file : null;
    }

    public function aboutStoryImage(): ?string
    {
        $file = trim((string) $this->get('about_story_image'));

        return $file !== '' ? $file : null;
    }

    public function siteUrl(): string
    {
        $url = trim((string) $this->get('site_url'));

        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return rtrim($url, '/');
        }

        return rtrim(base_url(), '/');
    }

    public function contactPhone(): ?string
    {
        $phone = trim((string) $this->get('contact_phone'));

        return $phone !== '' ? $phone : null;
    }

    /**
     * WhatsApp number in international format, digits only (no "+"), or null when unset/invalid.
     */
    public function whatsappNumber(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->get('whatsapp_number')) ?? '';

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }

    /**
     * Click-to-chat link for the footer WhatsApp button, or null until the admin configures a number.
     */
    public function whatsappUrl(): ?string
    {
        $number = $this->whatsappNumber();

        if ($number === null) {
            return null;
        }

        $url     = 'https://wa.me/' . $number;
        $message = trim((string) $this->get('whatsapp_message'));

        if ($message !== '') {
            $url .= '?text=' . rawurlencode($message);
        }

        return $url;
    }

    /**
     * Footer social icons: configured profiles plus WhatsApp when a number is set.
     * Only http(s) URLs are returned, so a bad stored value can never become an unsafe link.
     *
     * @return list<array{key: string, label: string, icon: string, url: string}>
     */
    public function socialLinks(): array
    {
        $links = [];

        foreach (self::SOCIAL_NETWORKS as $network => [$label, $icon]) {
            $url = trim((string) $this->get('social_' . $network));

            if ($url !== '' && preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                $links[] = ['key' => $network, 'label' => $label, 'icon' => $icon, 'url' => $url];
            }
        }

        $whatsapp = $this->whatsappUrl();

        if ($whatsapp !== null) {
            $links[] = ['key' => 'whatsapp', 'label' => 'WhatsApp', 'icon' => 'bi-whatsapp', 'url' => $whatsapp];
        }

        return $links;
    }

    public function footerText(): string
    {
        return trim((string) $this->get('footer_text'));
    }

    public function currencySymbol(): string
    {
        return trim((string) $this->get('currency_symbol'));
    }

    public function taxDisplay(): string
    {
        $value = (string) $this->get('tax_display', self::TAX_DISPLAY_NONE);

        return array_key_exists($value, self::TAX_DISPLAY_OPTIONS) ? $value : self::TAX_DISPLAY_NONE;
    }

    /**
     * Display-only tax note for course and checkout pricing (never calculates tax).
     */
    public function taxDisplayNote(): string
    {
        return match ($this->taxDisplay()) {
            self::TAX_DISPLAY_INCLUSIVE => 'Prices include applicable taxes.',
            self::TAX_DISPLAY_EXCLUSIVE => 'Prices exclude applicable taxes.',
            default                     => '',
        };
    }

    public function defaultCourseAccess(): string
    {
        $value = (string) $this->get('default_course_access', CourseModel::ACCESS_FREE);

        return array_key_exists($value, self::COURSE_ACCESS_OPTIONS) ? $value : CourseModel::ACCESS_FREE;
    }

    public function defaultEnrollmentStatus(): string
    {
        $value = (string) $this->get('default_enrollment_status', EnrollmentModel::STATUS_ACTIVE);

        return array_key_exists($value, self::ENROLLMENT_STATUS_OPTIONS) ? $value : EnrollmentModel::STATUS_ACTIVE;
    }

    public function checkoutMode(): string
    {
        $value = (string) $this->get('checkout_mode', self::CHECKOUT_MODE_GATEWAY);

        return array_key_exists($value, self::CHECKOUT_MODE_OPTIONS) ? $value : self::CHECKOUT_MODE_GATEWAY;
    }

    public function gatewayCheckoutEnabled(): bool
    {
        return in_array($this->checkoutMode(), [self::CHECKOUT_MODE_GATEWAY, self::CHECKOUT_MODE_BOTH], true);
    }

    public function externalLinksEnabled(): bool
    {
        return in_array($this->checkoutMode(), [self::CHECKOUT_MODE_EXTERNAL, self::CHECKOUT_MODE_BOTH], true);
    }

    /**
     * Announcement shown in the strip above the public menu, or null when off.
     */
    public function topStripText(): ?string
    {
        if ($this->get('top_strip_enabled', '0') !== '1') {
            return null;
        }

        $text = trim((string) $this->get('top_strip_text', ''));

        return $text !== '' ? $text : null;
    }

    /**
     * Whether the announcement strip stays pinned while the page scrolls.
     */
    public function topStripFixed(): bool
    {
        return $this->get('top_strip_fixed', '1') === '1';
    }

    /**
     * How additional testimonials load on public pages and the testimonials page.
     * `scroll` loads the next batch as the visitor reaches the end. Anything else
     * uses a Load more button.
     */
    public function testimonialsLoadMode(): string
    {
        return $this->get('testimonials_load_mode', 'button') === 'scroll' ? 'scroll' : 'button';
    }

    /**
     * Right-side navbar CTA button when external course selling is enabled.
     *
     * @return array{label: string, url: string, new_tab: bool}|null
     */
    public function headerCta(): ?array
    {
        if (! $this->externalLinksEnabled() || $this->get('header_cta_enabled', '0') !== '1') {
            return null;
        }

        $label = trim((string) $this->get('header_cta_label', ''));
        $raw   = SiteNavigation::safeUrl((string) $this->get('header_cta_url', ''));

        if ($label === '' || $raw === null) {
            return null;
        }

        $url = str_starts_with($raw, '/') ? site_url(ltrim($raw, '/')) : $raw;

        return [
            'label'   => $label,
            'url'     => $url,
            'new_tab' => $this->get('header_cta_new_tab', '0') === '1',
        ];
    }

    public function studentLoginEnabled(): bool
    {
        return $this->get('student_login_enabled', '1') === '1';
    }

    public function registrationEnabled(): bool
    {
        return $this->studentLoginEnabled() && $this->get('registration_enabled') === '1';
    }

    /**
     * Returns all non-secret settings merged with defaults.
     * Sensitive keys are strictly excluded so they never leak into views.
     *
     * @return array<string, string|null>
     */
    public function all(): array
    {
        if ($this->values === null) {
            $raw    = $this->loadRaw();
            $public = array_diff_key($raw, array_flip(self::SENSITIVE_KEYS));

            $this->values = array_merge(self::defaults(), $public);
        }

        return $this->values;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        if (in_array($key, self::SENSITIVE_KEYS, true)) {
            return $default;
        }

        return $this->all()[$key] ?? $default;
    }

    /**
     * Whether a non-empty encrypted secret is stored in the database.
     */
    public function hasSecret(string $key): bool
    {
        if (! in_array($key, self::SENSITIVE_KEYS, true)) {
            return false;
        }

        $stored = $this->loadRaw()[$key] ?? null;

        return is_string($stored) && $stored !== '';
    }

    /**
     * Decrypts and returns a stored secret credential on the server only.
     * Returns an empty string when unset or unreadable.
     */
    public function secret(string $key): string
    {
        if (! in_array($key, self::SENSITIVE_KEYS, true)) {
            return '';
        }

        $stored = $this->loadRaw()[$key] ?? null;

        if (! is_string($stored) || $stored === '') {
            return '';
        }

        if (! str_starts_with($stored, self::ENCRYPTED_PREFIX)) {
            return '';
        }

        if (! $this->canEncryptSecrets()) {
            log_message('warning', 'Cannot decrypt setting "{key}": encryption.key is not configured.', ['key' => $key]);

            return '';
        }

        $cipher = base64_decode(substr($stored, strlen(self::ENCRYPTED_PREFIX)), true);

        if ($cipher === false) {
            return '';
        }

        try {
            return (string) Services::encrypter()->decrypt($cipher);
        } catch (\Throwable $e) {
            log_message('warning', 'Unable to decrypt stored setting "{key}".', ['key' => $key]);

            return '';
        }
    }

    public function canEncryptSecrets(): bool
    {
        return trim((string) config(Encryption::class)->key) !== '';
    }

    /**
     * Applies database-stored payment settings onto a Payments config clone
     * whenever the corresponding environment variable is not set.
     * Environment variables always take precedence over database values, and
     * key pairs are never mixed across environment/database sources or modes.
     */
    public function applyPaymentSettings(Payments $config): Payments
    {
        $resolved = clone $config;

        if ($resolved->appBaseUrl === '') {
            $resolved->appBaseUrl = $this->siteUrl();
        }

        $dbGateway = trim((string) $this->get('payment_gateway', ''));
        if ($dbGateway !== '' && isset($resolved->gateways[$dbGateway])) {
            $resolved->defaultGateway = $dbGateway;
        }

        $envMode      = strtolower(trim((string) (env('RAZORPAY_MODE') ?? '')));
        $dbMode       = strtolower(trim((string) $this->get('razorpay_mode', '')));
        $envHasKeyId  = $resolved->razorpayKeyId !== '';
        $envHasSecret = $resolved->razorpayKeySecret !== '';

        if ($envMode === '') {
            if ($dbMode !== '') {
                $resolved->razorpayMode = $dbMode;
            }
        }

        $modeMatchesDb = $envMode === '' || $dbMode === '' || $envMode === $dbMode;

        // Keep API Key ID and Key Secret from the same source and mode to avoid
        // accidentally pairing a live key with a test secret or vice versa.
        if ($modeMatchesDb && ! $envHasKeyId && ! $envHasSecret) {
            $resolved->razorpayKeyId     = trim((string) $this->get('razorpay_key_id', ''));
            $resolved->razorpayKeySecret = $this->secret('razorpay_key_secret');
        }

        if ($modeMatchesDb && $resolved->razorpayWebhookSecret === '') {
            $resolved->razorpayWebhookSecret = $this->secret('razorpay_webhook_secret');
        }

        $capture = $this->get('razorpay_capture_authorized');
        if ($capture !== null && $capture !== '') {
            $resolved->captureAuthorizedPayments = $capture === '1';
        }

        return $resolved;
    }

    /**
     * Persists settings atomically. Sensitive keys in $secrets are encrypted
     * before storage (empty string clears a stored secret).
     *
     * @param array<string, string|null> $values  Non-secret settings
     * @param array<string, string>      $secrets Sensitive settings (plaintext or '' to clear)
     */
    public function save(array $values, ?BaseConnection $db = null, array $secrets = []): void
    {
        // Never allow plaintext secrets through $values.
        $values = array_diff_key($values, array_flip(self::SENSITIVE_KEYS));

        $encodedSecrets = [];

        foreach ($secrets as $key => $plaintext) {
            if (! in_array($key, self::SENSITIVE_KEYS, true)) {
                continue;
            }

            if ($plaintext === '') {
                $encodedSecrets[$key] = '';

                continue;
            }

            if (! $this->canEncryptSecrets()) {
                throw new RuntimeException('Set encryption.key in .env before storing gateway secrets in the database.');
            }

            $encodedSecrets[$key] = self::ENCRYPTED_PREFIX . base64_encode(Services::encrypter()->encrypt($plaintext));
        }

        $db ??= Database::connect();
        $db->transBegin();

        try {
            foreach (array_merge($values, $encodedSecrets) as $key => $value) {
                if (! $this->model->setValue($key, $value)) {
                    throw new RuntimeException("Unable to save setting '{$key}'.");
                }
            }

            if ($db->transStatus() === false) {
                throw new RuntimeException('Database transaction failed while saving settings.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();

            throw $e;
        }

        $this->raw    = null;
        $this->values = null;
    }

    /**
     * @return array<string, string|null>
     */
    private function loadRaw(): array
    {
        if ($this->raw === null) {
            try {
                $this->raw = $this->model->getAllKeyValue();
            } catch (\Throwable $e) {
                log_message('warning', 'Settings could not be loaded from the database: {message}', ['message' => $e->getMessage()]);
                $this->raw = [];
            }
        }

        return $this->raw;
    }
}
