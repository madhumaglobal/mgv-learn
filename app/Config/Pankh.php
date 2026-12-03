<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Pankh LMS application metadata and platform defaults.
 *
 * Values can be overridden via environment variables using the `pankh.` prefix,
 * e.g. `pankh.appName`, `pankh.tagline`, `pankh.supportEmail`.
 */
class Pankh extends BaseConfig
{
    public string $appName = 'Pankh LMS';

    public string $tagline = 'Your Courses. Your Platform.';

    public string $version = '0.1.0-dev';

    public string $supportEmail = '';
}
