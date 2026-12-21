<?php

namespace App\Services;

use App\Exceptions\ProductProException;
use Config\MgOne;

/**
 * Site-level Pro license. The free MGV Learn core stays available either way.
 */
class ProductProLicense
{
    public const KEY_STATUS  = 'pro_license_status';
    public const KEY_EXPIRES = 'pro_license_expires_at';
    public const KEY_CHECKED = 'pro_license_checked_at';
    public const KEY_PREFIX  = 'pro_license_prefix';

    public function __construct(
        private readonly ?SettingsService $settings = null,
        private readonly ?ProductProClient $client = null,
        private readonly ?MgOne $mgOne = null,
    ) {
    }

    public function isPro(): bool
    {
        $this->refreshIfStale();

        if ($this->settings()->get(self::KEY_STATUS) !== 'valid') {
            return false;
        }

        $expires = $this->settings()->get(self::KEY_EXPIRES);

        if (is_string($expires) && $expires !== '' && strtotime($expires) !== false && strtotime($expires) < time()) {
            return false;
        }

        return $this->settings()->hasSecret('pro_license_key');
    }

    public function prefix(): string
    {
        return (string) $this->settings()->get(self::KEY_PREFIX, '');
    }

    public function expiresAt(): ?string
    {
        $expires = $this->settings()->get(self::KEY_EXPIRES);

        return is_string($expires) && $expires !== '' ? $expires : null;
    }

    /**
     * @throws ProductProException
     */
    public function activate(string $licenseKey, string $siteUrl): void
    {
        $licenseKey = trim($licenseKey);

        if ($licenseKey === '') {
            throw new ProductProException('Enter the Pro license key from your Madhuma Global account.');
        }

        $result = $this->client()->validate($licenseKey, $siteUrl);

        if (! $result['valid']) {
            throw new ProductProException('That Pro license is not valid for MGV Learn.');
        }

        $this->settings()->save([
            self::KEY_STATUS  => 'valid',
            self::KEY_EXPIRES => $result['expires_at'] ?? '',
            self::KEY_CHECKED => (string) time(),
            self::KEY_PREFIX  => substr($licenseKey, 0, 12),
        ], null, [
            'pro_license_key' => $licenseKey,
        ]);
    }

    public function clear(): void
    {
        $this->settings()->save([
            self::KEY_STATUS  => '',
            self::KEY_EXPIRES => '',
            self::KEY_CHECKED => '',
            self::KEY_PREFIX  => '',
        ], null, [
            'pro_license_key' => '',
        ]);
    }

    private function refreshIfStale(): void
    {
        if (! $this->settings()->hasSecret('pro_license_key')) {
            return;
        }

        $checked = (int) $this->settings()->get(self::KEY_CHECKED, '0');
        $ttl     = $this->mgOne()->validateCacheSeconds;

        if ($checked > 0 && (time() - $checked) < $ttl) {
            return;
        }

        $key = $this->settings()->secret('pro_license_key');

        if ($key === '') {
            return;
        }

        try {
            $siteUrl = $this->settings()->siteUrl();
            $result  = $this->client()->validate($key, $siteUrl);

            $this->settings()->save([
                self::KEY_STATUS  => $result['valid'] ? 'valid' : 'invalid',
                self::KEY_EXPIRES => $result['expires_at'] ?? '',
                self::KEY_CHECKED => (string) time(),
            ]);
        } catch (ProductProException) {
            $grace = $this->mgOne()->offlineGraceSeconds;

            if ($checked > 0 && (time() - $checked) > $grace) {
                $this->settings()->save([
                    self::KEY_STATUS => 'invalid',
                ]);
            }
        }
    }

    private function settings(): SettingsService
    {
        return $this->settings ?? service('siteSettings');
    }

    private function client(): ProductProClient
    {
        return $this->client ?? service('productProClient');
    }

    private function mgOne(): MgOne
    {
        return $this->mgOne ?? config(MgOne::class);
    }
}
