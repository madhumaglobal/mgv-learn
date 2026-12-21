<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * MGV Learn application metadata and platform defaults.
 *
 * Values can be overridden via environment variables using the `mgv.` prefix,
 * e.g. `mgv.appName`, `mgv.tagline`, `mgv.supportEmail`.
 */
class MGV extends BaseConfig
{
    public string $appName = 'MGV Learn';

    public string $tagline = 'Your Courses. Your Platform.';

    public string $version = '1.1.1';

    /**
     * Temporary local preview. Set mgv.previewUpdate to a higher version, such as
     * 1.2.0, to show the update banner and Updates page. Leave empty for the real check.
     */
    public string $previewUpdate = '';

    public string $supportEmail = '';

    /**
     * Madhuma Global account and ticket Support. Override via mgv.vendor* env keys.
     */
    public string $vendorName = 'Madhuma Global';

    public string $vendorUrl = 'https://madhumaglobal.com';

    public string $vendorEmail = 'hi@madhumaglobal.com';

    public string $vendorPhone = '+91 83589 95599';

    public string $vendorPhoneTel = '+918358995599';

    public string $vendorWhatsapp = '918358995599';
}
