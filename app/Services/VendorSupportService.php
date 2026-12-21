<?php

namespace App\Services;

use Config\MGV;

/**
 * Admin → Support: Madhuma Global account tickets and professional services.
 */
class VendorSupportService
{
    public const TYPE_SUPPORT = 'support';
    public const TYPE_SERVICE = 'service';

    public const TYPES = [self::TYPE_SUPPORT, self::TYPE_SERVICE];

    public function __construct(
        private readonly ?MGV $mgv = null,
        private readonly ?VendorSupportClient $client = null,
    ) {
    }

    private function mgv(): MGV
    {
        return $this->mgv ?? config(MGV::class);
    }

    /**
     * @return array{
     *     name: string,
     *     url: string,
     *     email: string,
     *     phone: string,
     *     phoneTel: string,
     *     whatsappUrl: string,
     *     contactUrl: string,
     *     servicesUrl: string,
     *     portalLoginUrl: string,
     *     portalTicketsUrl: string,
     *     productUrl: string,
     *     proCheckoutUrl: string
     * }
     */
    public function vendor(): array
    {
        $mgv      = $this->mgv();
        $whatsapp = preg_replace('/\D+/', '', $mgv->vendorWhatsapp) ?: '918358995599';
        $base     = rtrim($mgv->vendorUrl !== '' ? $mgv->vendorUrl : 'https://madhumaglobal.com', '/');
        $client = $this->client ?? ($this->mgv !== null
            ? new VendorSupportClient(mgv: $mgv)
            : service('vendorSupportClient'));

        return [
            'name'             => $mgv->vendorName !== '' ? $mgv->vendorName : 'Madhuma Global',
            'url'              => $base . '/',
            'email'            => $mgv->vendorEmail !== '' ? $mgv->vendorEmail : 'hi@madhumaglobal.com',
            'phone'            => $mgv->vendorPhone !== '' ? $mgv->vendorPhone : '+91 83589 95599',
            'phoneTel'         => $mgv->vendorPhoneTel !== '' ? $mgv->vendorPhoneTel : '+918358995599',
            'whatsappUrl'      => 'https://wa.me/' . $whatsapp,
            'contactUrl'       => $base . '/contact',
            'servicesUrl'      => $base . '/services',
            'portalLoginUrl'   => $client->portalLoginUrl(),
            'portalTicketsUrl' => $client->portalTicketsUrl(),
            'productUrl'       => $base . '/products/mgv-learn',
            'proCheckoutUrl'   => $base . '/products/mgv-learn/pro',
        ];
    }

    /**
     * Distinct plan requests shown in the admin panel.
     *
     * @return list<array{slug: string, name: string, summary: string, action: string, href: string, icon: string}>
     */
    public function planRequests(): array
    {
        $vendor = $this->vendor();

        return [
            [
                'slug'    => 'upgrade-pro',
                'name'    => 'Upgrade to Pro',
                'summary' => 'Get the annual Pro license for this MGV Learn site.',
                'action'  => 'Upgrade',
                'href'    => $vendor['proCheckoutUrl'],
                'icon'    => 'bi-award',
            ],
            [
                'slug'    => 'managed-setup',
                'name'    => 'Request Setup',
                'summary' => 'Ask for Managed Cloud or done-for-you setup of this site.',
                'action'  => 'Request',
                'href'    => '',
                'icon'    => 'bi-cloud-check',
            ],
            [
                'slug'    => 'custom-quote',
                'name'    => 'Request Quote',
                'summary' => 'Ask for a custom quote for work beyond Pro and setup.',
                'action'  => 'Request',
                'href'    => '',
                'icon'    => 'bi-chat-square-quote',
            ],
        ];
    }

    /**
     * Services the admin can request from Madhuma Global.
     *
     * @return list<array{slug: string, name: string, summary: string, url: string, icon: string}>
     */
    public function services(): array
    {
        $base = rtrim($this->vendor()['url'], '/');

        return [
            [
                'slug'    => 'managed-setup',
                'name'    => 'Request Setup',
                'summary' => 'Managed Cloud or done-for-you setup of this MGV Learn site.',
                'url'     => $base . '/services',
                'icon'    => 'bi-cloud-check',
            ],
            [
                'slug'    => 'custom-quote',
                'name'    => 'Request Quote',
                'summary' => 'A custom quote for work beyond the Pro license and setup.',
                'url'     => $base . '/services',
                'icon'    => 'bi-chat-square-quote',
            ],
            [
                'slug'    => 'mgv-setup',
                'name'    => 'MGV Learn setup',
                'summary' => 'Help installing, configuring, or hosting this MGV Learn site.',
                'url'     => $base . '/services',
                'icon'    => 'bi-mortarboard',
            ],
            [
                'slug'    => 'custom-apps',
                'name'    => 'Custom Apps',
                'summary' => 'A custom App built for this LMS: extra features, integrations, or workflows.',
                'url'     => $base . '/services',
                'icon'    => 'bi-grid-3x3-gap',
            ],
            [
                'slug'    => 'custom-themes',
                'name'    => 'Custom Themes',
                'summary' => 'A custom look for the public site, student portal, and lesson player.',
                'url'     => $base . '/services',
                'icon'    => 'bi-palette',
            ],
            [
                'slug'    => 'ai-chatbots',
                'name'    => 'AI chatbots and agents',
                'summary' => 'An assistant on your website or WhatsApp that answers approved FAQs and captures leads.',
                'url'     => $base . '/services',
                'icon'    => 'bi-chat-dots',
            ],
            [
                'slug'    => 'workflow-automation',
                'name'    => 'AI workflow automation',
                'summary' => 'Connect the tools you already use and automate everyday follow-up.',
                'url'     => $base . '/services',
                'icon'    => 'bi-diagram-3',
            ],
            [
                'slug'    => 'websites',
                'name'    => 'Websites and landing pages',
                'summary' => 'A compact company website or campaign page, with accounts in your name.',
                'url'     => $base . '/services',
                'icon'    => 'bi-globe2',
            ],
            [
                'slug'    => 'software',
                'name'    => 'Software and web apps',
                'summary' => 'Custom web applications, dashboards, APIs, and internal tools.',
                'url'     => $base . '/services',
                'icon'    => 'bi-code-slash',
            ],
            [
                'slug'    => 'erp',
                'name'    => 'ERP solutions',
                'summary' => 'Custom or open-source ERP for small and mid-size businesses.',
                'url'     => $base . '/services',
                'icon'    => 'bi-boxes',
            ],
            [
                'slug'    => 'mobile-apps',
                'name'    => 'Mobile apps',
                'summary' => 'Android and iOS apps, progressive web apps, and app support.',
                'url'     => $base . '/services',
                'icon'    => 'bi-phone',
            ],
            [
                'slug'    => 'digital-marketing',
                'name'    => 'Digital marketing',
                'summary' => 'SEO, local SEO, social media, content, and branding.',
                'url'     => $base . '/services',
                'icon'    => 'bi-megaphone',
            ],
        ];
    }

    /**
     * @return array{slug: string, name: string, summary: string, url: string, icon: string}|null
     */
    public function findService(string $slug): ?array
    {
        foreach ($this->services() as $service) {
            if ($service['slug'] === $slug) {
                return $service;
            }
        }

        return null;
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'open'                 => 'Open',
            'pending'              => 'In progress',
            'waiting_on_customer'  => 'Waiting for you',
            'resolved'             => 'Resolved',
            'closed'               => 'Closed',
            default                => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    public function statusClass(string $status): string
    {
        return match ($status) {
            'waiting_on_customer' => 'text-bg-warning',
            'resolved'            => 'text-bg-success',
            'closed'              => 'text-bg-secondary',
            'pending'             => 'text-bg-info',
            default               => 'text-bg-primary',
        };
    }
}
