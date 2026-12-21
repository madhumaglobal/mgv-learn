<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * MG One API connection used by Support, Pro, updates, and installation reports.
 *
 * Override with mgone.* env keys. Older marketplace.* keys still work.
 */
class MgOne extends BaseConfig
{
    /**
     * Base URL for the MG One API, with no trailing slash.
     * Example: https://madhumaglobal.com/api/v1
     */
    public string $baseUrl = 'https://madhumaglobal.com/api/v1';

    /**
     * Catalog product code sent to MG One.
     */
    public string $productCode = 'mgv-learn';

    /**
     * HTTP timeout in seconds for MG One calls.
     */
    public int $timeout = 15;

    /**
     * Re-validate a stored license if the last check is older than this many seconds.
     */
    public int $validateCacheSeconds = 86400;

    /**
     * Keep last-known-good Pro status when the API is unreachable, up to this many seconds
     * after the last successful validation.
     */
    public int $offlineGraceSeconds = 604800;

    public function __construct()
    {
        parent::__construct();

        $this->applyLegacyEnv('baseUrl', 'marketplace.baseUrl');
        $this->applyLegacyEnv('productCode', 'marketplace.productCode');
        $this->applyLegacyEnv('timeout', 'marketplace.timeout');
        $this->applyLegacyEnv('validateCacheSeconds', 'marketplace.validateCacheSeconds');
        $this->applyLegacyEnv('offlineGraceSeconds', 'marketplace.offlineGraceSeconds');

        $this->baseUrl = rtrim($this->baseUrl, '/');
        $this->timeout = (int) $this->timeout;
        $this->validateCacheSeconds = (int) $this->validateCacheSeconds;
        $this->offlineGraceSeconds = (int) $this->offlineGraceSeconds;
    }

    private function applyLegacyEnv(string $property, string $legacyKey): void
    {
        $currentKey = 'mgone.' . $property;
        if (env($currentKey) !== null) {
            return;
        }

        $legacy = env($legacyKey);
        if ($legacy === null || $legacy === '') {
            return;
        }

        $this->{$property} = $legacy;
    }
}
