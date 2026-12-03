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

    public string $version = '0.1.0-dev';

    public string $supportEmail = '';
}
