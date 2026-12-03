<?php

namespace App\Libraries;

/**
 * Parses video links from supported providers into canonical URLs and
 * embed URLs built from validated IDs only.
 *
 * Only plain links are accepted: embed codes, iframe HTML, other hosts,
 * credentials, custom ports, and non-HTTP schemes are rejected. Embed URLs
 * are never derived from user input beyond the validated video ID.
 */
final class VideoEmbed
{
    public const YOUTUBE = 'youtube';
    public const VIMEO   = 'vimeo';

    private const YOUTUBE_HOSTS = [
        'youtube.com', 'www.youtube.com', 'm.youtube.com',
        'youtube-nocookie.com', 'www.youtube-nocookie.com',
        'youtu.be',
    ];

    private const VIMEO_HOSTS = ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];

    /**
     * @return array<string, string> Provider key => display name
     */
    public static function providers(): array
    {
        return [self::YOUTUBE => 'YouTube', self::VIMEO => 'Vimeo'];
    }

    /**
     * @return array{provider: string, id: string, url: string, embedUrl: string}|null
     */
    public static function parse(?string $input): ?array
    {
        $input = trim((string) $input);

        if ($input === '' || strlen($input) > 500 || preg_match('/[\s<>"\'`\\\\]/', $input) === 1) {
            return null;
        }

        $parts = parse_url($input);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            return self::youtube($host, $path, $query);
        }

        if (in_array($host, self::VIMEO_HOSTS, true)) {
            return self::vimeo($host, $path, $query);
        }

        return null;
    }

    /**
     * Returns the canonical link for a supported video URL, or null.
     */
    public static function normalize(?string $input): ?string
    {
        return self::parse($input)['url'] ?? null;
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return array{provider: string, id: string, url: string, embedUrl: string}|null
     */
    private static function youtube(string $host, string $path, array $query): ?array
    {
        $id = null;

        if ($host === 'youtu.be') {
            $id = explode('/', ltrim($path, '/'))[0];
        } elseif (rtrim($path, '/') === '/watch') {
            $id = is_string($query['v'] ?? null) ? $query['v'] : null;
        } elseif (preg_match('#^/(?:embed|shorts|live|v)/([^/]+)/?$#', $path, $matches) === 1) {
            $id = $matches[1];
        }

        if ($id === null || preg_match('/^[A-Za-z0-9_-]{11}$/', $id) !== 1) {
            return null;
        }

        return [
            'provider' => self::YOUTUBE,
            'id'       => $id,
            'url'      => 'https://www.youtube.com/watch?v=' . $id,
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0',
        ];
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return array{provider: string, id: string, url: string, embedUrl: string}|null
     */
    private static function vimeo(string $host, string $path, array $query): ?array
    {
        $pattern = $host === 'player.vimeo.com'
            ? '#^/video/(\d{1,12})/?$#'
            : '#^/(?:channels/[\w-]+/|groups/[\w-]+/videos/)?(\d{1,12})(?:/([a-f0-9]{6,20}))?/?$#';

        if (preg_match($pattern, $path, $matches) !== 1) {
            return null;
        }

        $id   = $matches[1];
        $hash = $matches[2] ?? null;

        if (($hash === null || $hash === '') && is_string($query['h'] ?? null)) {
            $hash = $query['h'];
        }

        if ($hash !== null && $hash !== '' && preg_match('/^[a-f0-9]{6,20}$/', $hash) !== 1) {
            return null;
        }

        $hasHash = $hash !== null && $hash !== '';

        return [
            'provider' => self::VIMEO,
            'id'       => $id,
            'url'      => 'https://vimeo.com/' . $id . ($hasHash ? '/' . $hash : ''),
            'embedUrl' => 'https://player.vimeo.com/video/' . $id . ($hasHash ? '?h=' . $hash : ''),
        ];
    }
}
