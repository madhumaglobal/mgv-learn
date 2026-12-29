<?php

/**
 * MGV Learn view helpers.
 */

if (! function_exists('field_error')) {
    /**
     * Inline validation message for a form field (escaped).
     */
    function field_error(string $field): string
    {
        $errors = validation_errors();

        if (! isset($errors[$field])) {
            return '';
        }

        return '<div class="invalid-feedback d-block">' . esc($errors[$field]) . '</div>';
    }
}

if (! function_exists('invalid_class')) {
    /**
     * Returns Bootstrap's `is-invalid` class when the field has a validation error.
     */
    function invalid_class(string $field): string
    {
        return isset(validation_errors()[$field]) ? ' is-invalid' : '';
    }
}

if (! function_exists('format_money')) {
    function format_money(float|int|string|null $amount, string $currency = 'USD', ?string $symbol = null): string
    {
        $value    = (float) ($amount ?? 0);
        $currency = strtoupper($currency);

        if ($symbol === null) {
            try {
                $settings = service('siteSettings');
                $default  = strtoupper((string) $settings->get('default_currency', 'USD'));
                $custom   = $settings->currencySymbol();

                if ($custom !== '' && $currency === $default) {
                    $symbol = $custom;
                }
            } catch (\Throwable) {
                // Fall back cleanly if services are unavailable.
            }
        }

        if ($symbol !== null && $symbol !== '') {
            $sign = $value < 0 ? '-' : '';

            return $sign . $symbol . number_format(abs($value), 2);
        }

        if (class_exists(NumberFormatter::class)) {
            $formatter = new NumberFormatter(service('request')->getLocale() ?: 'en', NumberFormatter::CURRENCY);
            $formatted = $formatter->formatCurrency($value, $currency);

            if ($formatted !== false) {
                return $formatted;
            }
        }

        return $currency . ' ' . number_format($value, 2);
    }
}

if (! function_exists('format_datetime')) {
    function format_datetime(?string $value, string $format = 'M j, Y g:i A'): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? '—' : date($format, $timestamp);
    }
}

if (! function_exists('media_url')) {
    /**
     * Public URL for a stored upload. The extension is joined with a hyphen
     * (`<hash>-jpg`) because many web servers treat URLs ending in `.jpg` or
     * `.png` as static files and never pass them to the application.
     */
    function media_url(string $route, string $filename): string
    {
        return url_to($route, str_replace('.', '-', $filename));
    }
}

if (! function_exists('course_thumbnail_url')) {
    /**
     * Public URL for a stored course thumbnail, or null when there is none.
     */
    function course_thumbnail_url(?string $filename): ?string
    {
        if ($filename === null || preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $filename) !== 1) {
            return null;
        }

        return media_url('media.course.thumbnail', $filename);
    }
}

if (! function_exists('site_asset_url')) {
    /**
     * Public URL for a stored site branding image (logo or favicon), or null.
     */
    function site_asset_url(?string $filename): ?string
    {
        if ($filename === null || preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $filename) !== 1) {
            return null;
        }

        return media_url('media.site.asset', $filename);
    }
}

if (! function_exists('avatar_url')) {
    /**
     * URL for a stored profile photo, or null when there is no photo.
     */
    function avatar_url(?string $filename): ?string
    {
        if ($filename === null || $filename === '' || preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $filename) !== 1) {
            return null;
        }

        return media_url('media.avatar', $filename);
    }
}

if (! function_exists('blog_image_url')) {
    /**
     * URL for a stored blog featured image, or null when there is no image.
     */
    function blog_image_url(?string $filename): ?string
    {
        if ($filename === null || $filename === '' || preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $filename) !== 1) {
            return null;
        }

        return media_url('media.blog.image', $filename);
    }
}

if (! function_exists('content_image_url')) {
    /**
     * URL for an image embedded in formatted content, or null for an invalid name.
     */
    function content_image_url(?string $filename): ?string
    {
        if ($filename === null || preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $filename) !== 1) {
            return null;
        }

        return media_url('media.content.image', $filename);
    }
}

if (! function_exists('testimonial_rating')) {
    /**
     * Star rating of 1–5, or null when the testimonial has no rating.
     *
     * @param array<string, mixed> $item
     */
    function testimonial_rating(array $item): ?int
    {
        if (! isset($item['rating']) || $item['rating'] === '' || $item['rating'] === null) {
            return null;
        }

        $rating = (int) $item['rating'];

        return ($rating >= 1 && $rating <= 5) ? $rating : null;
    }
}

if (! function_exists('top_strip_html')) {
    /**
     * Strip announcement HTML. Plain text is escaped. A web address, or an
     * <a href> with a safe address, becomes a link.
     */
    function top_strip_html(string $text): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $anchor = static function (string $url, string $label): ?string {
            $safe  = \App\Services\SiteNavigation::safeUrl(html_entity_decode(trim($url), ENT_QUOTES));
            $label = trim(strip_tags(html_entity_decode($label, ENT_QUOTES)));

            if ($safe === null || $label === '') {
                return null;
            }

            $external = preg_match('#^https?://#i', $safe) === 1;
            $attrs    = $external ? ' target="_blank" rel="noopener noreferrer"' : '';

            return '<a href="' . esc($safe, 'attr') . '"' . $attrs . '>' . esc($label) . '</a>';
        };

        $slots  = [];
        $marked = preg_replace_callback(
            '/<a\b[^>]*\bhref\s*=\s*(["\'])([^"\']*)\1[^>]*>(.*?)<\/a>/is',
            static function (array $match) use (&$slots, $anchor): string {
                $html = $anchor($match[2], $match[3]);

                if ($html === null) {
                    return $match[0];
                }

                $token = "\x1E" . count($slots) . "\x1E";
                $slots[$token] = $html;

                return $token;
            },
            $text
        ) ?? $text;

        $escaped = esc($marked);
        $linked  = preg_replace_callback(
            '#(?:https?://|mailto:)[^\s<]+#i',
            static function (array $match) use ($anchor): string {
                $decoded = html_entity_decode($match[0], ENT_QUOTES);
                $trimmed = rtrim($decoded, '.,;:!?)');
                $html    = $anchor($trimmed, $trimmed);

                if ($html === null) {
                    return $match[0];
                }

                return $html . esc(substr($decoded, strlen($trimmed)));
            },
            $escaped
        ) ?? $escaped;

        return $slots === [] ? $linked : strtr($linked, $slots);
    }
}

if (! function_exists('testimonial_video_url')) {
    /**
     * Public URL for an uploaded testimonial video, or null.
     */
    function testimonial_video_url(?string $filename): ?string
    {
        if ($filename === null || preg_match('/^[a-f0-9]{32}\.(?:mp4|webm)$/', $filename) !== 1) {
            return null;
        }

        return media_url('media.testimonial.video', $filename);
    }
}

if (! function_exists('format_duration')) {
    /**
     * Formats a duration in seconds as e.g. "12 min" or "1 hr 5 min".
     */
    function format_duration(int|string|null $seconds): string
    {
        $minutes = (int) ceil(((int) $seconds) / 60);

        if ($minutes <= 0) {
            return '';
        }

        if ($minutes < 60) {
            return $minutes . ' min';
        }

        $hours = intdiv($minutes, 60);
        $rest  = $minutes % 60;

        return $hours . ' hr' . ($rest > 0 ? ' ' . $rest . ' min' : '');
    }
}

if (! function_exists('format_paragraphs')) {
    /**
     * Renders plain text as escaped paragraphs: blank lines split paragraphs,
     * single newlines become line breaks. No HTML from the input is kept.
     */
    function format_paragraphs(?string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));

        if ($text === '') {
            return '';
        }

        $html = '';

        foreach (preg_split('/\n{2,}/', $text) ?: [] as $paragraph) {
            $html .= '<p>' . nl2br(esc(trim($paragraph)), false) . '</p>';
        }

        return $html;
    }
}

if (! function_exists('format_page_content')) {
    /**
     * Renders admin-written page content. All text is escaped first; only a small
     * set of formatting (headings, lists, bold, links) is turned into HTML:
     *
     *   ## Heading / ### Smaller heading
     *   - bullet item            1. numbered item
     *   **bold text**            _italic text_
     *   [link text](https://example.com)
     *   ![image description](/media/content/<uploaded file>)
     *
     * Blank lines separate paragraphs. Link URLs must pass SiteNavigation::safeUrl().
     */
    function format_page_content(?string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));

        if ($text === '') {
            return '';
        }

        $inline = static function (string $raw): string {
            $html = esc($raw);
            $html = preg_replace_callback(
                '/\*\*(.+?)\*\*/s',
                static fn (array $match): string => '<strong>' . $match[1] . '</strong>',
                $html
            ) ?? $html;
            $html = preg_replace_callback(
                '/(?<![\w])_(.+?)_(?![\w])/s',
                static fn (array $match): string => '<em>' . $match[1] . '</em>',
                $html
            ) ?? $html;

            return preg_replace_callback(
                '/\[([^\]]+)\]\(([^)\s]+)\)/',
                static function (array $m): string {
                    $url = \App\Services\SiteNavigation::safeUrl(html_entity_decode($m[2], ENT_QUOTES));

                    if ($url === null) {
                        return $m[0];
                    }

                    $isPath = str_starts_with($url, '/');
                    $href   = $isPath ? site_url(ltrim($url, '/')) : $url;
                    $rel    = $isPath ? '' : ' rel="noopener"';

                    return '<a href="' . esc($href, 'attr') . '"' . $rel . '>' . $m[1] . '</a>';
                },
                $html
            ) ?? $html;
        };

        $html      = '';
        $paragraph = [];
        $listType  = null;
        $items     = [];

        $flushParagraph = static function () use (&$html, &$paragraph, $inline): void {
            if ($paragraph !== []) {
                $html .= '<p>' . implode('<br>', array_map($inline, $paragraph)) . '</p>';
                $paragraph = [];
            }
        };
        $flushList = static function () use (&$html, &$listType, &$items, $inline): void {
            if ($listType !== null && $items !== []) {
                $html .= '<' . $listType . '>'
                    . implode('', array_map(static fn (string $item): string => '<li>' . $inline($item) . '</li>', $items))
                    . '</' . $listType . '>';
            }

            $listType = null;
            $items    = [];
        };

        foreach (explode("\n", $text) as $line) {
            $line = rtrim($line);

            if ($line === '') {
                $flushParagraph();
                $flushList();
            } elseif (preg_match(\App\Libraries\ContentImages::LINE_PATTERN, $line, $m) === 1) {
                $flushParagraph();
                $flushList();
                $html .= '<p><img src="' . esc((string) content_image_url($m[2]), 'attr') . '" alt="' . esc(trim($m[1]), 'attr') . '" loading="lazy"></p>';
            } elseif (preg_match('/^(#{2,3})\s+(.+)$/', $line, $m) === 1) {
                $flushParagraph();
                $flushList();
                $tag   = strlen($m[1]) === 2 ? 'h2' : 'h3';
                $html .= '<' . $tag . '>' . $inline($m[2]) . '</' . $tag . '>';
            } elseif (preg_match('/^[-*]\s+(.+)$/', $line, $m) === 1) {
                $flushParagraph();

                if ($listType !== 'ul') {
                    $flushList();
                    $listType = 'ul';
                }

                $items[] = $m[1];
            } elseif (preg_match('/^\d+[.)]\s+(.+)$/', $line, $m) === 1) {
                $flushParagraph();

                if ($listType !== 'ol') {
                    $flushList();
                    $listType = 'ol';
                }

                $items[] = $m[1];
            } else {
                $flushList();
                $paragraph[] = $line;
            }
        }

        $flushParagraph();
        $flushList();

        return $html;
    }
}

if (! function_exists('lesson_type_icon')) {
    function lesson_type_icon(?string $type): string
    {
        return match ($type) {
            'video' => 'bi-play-circle',
            'pdf'   => 'bi-file-earmark-pdf',
            default => 'bi-file-text',
        };
    }
}

if (! function_exists('lesson_type_label')) {
    function lesson_type_label(?string $type): string
    {
        return match ($type) {
            'video' => 'Video',
            'pdf'   => 'PDF',
            default => 'Text',
        };
    }
}

if (! function_exists('brand_palette_css')) {
    /**
     * CSS custom properties derived from validated #rrggbb primary and secondary
     * brand colors (see SettingsService::brandColor() / secondaryColor()).
     */
    function brand_palette_css(string $hex, ?string $secondaryHex = null): string
    {
        $rules = [];

        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $m) === 1) {
            $rgb = [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])];
            $mix = static fn (array $toward, float $amount): string => vsprintf('#%02x%02x%02x', array_map(
                static fn (int $channel, int $target): int => (int) round($channel + ($target - $channel) * $amount),
                $rgb,
                $toward
            ));

            $base    = strtolower($hex);
            $hover   = $mix([0, 0, 0], 0.18);
            $soft    = $mix([255, 255, 255], 0.92);
            $border  = $mix([255, 255, 255], 0.7);
            $triple  = implode(', ', $rgb);
            $rules[] = "--mgv-primary:{$base};--mgv-primary-hover:{$hover};--mgv-primary-soft:{$soft};"
                . "--mgv-primary-border:{$border};--bs-primary:{$base};--bs-primary-rgb:{$triple};"
                . "--bs-link-color:{$base};--bs-link-color-rgb:{$triple};--bs-link-hover-color:{$hover};";
        }

        if ($secondaryHex !== null && preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $secondaryHex, $s) === 1) {
            $sRgb    = [hexdec($s[1]), hexdec($s[2]), hexdec($s[3])];
            $sBase   = strtolower($secondaryHex);
            $sTriple = implode(', ', $sRgb);
            $rules[] = "--mgv-secondary:{$sBase};--mgv-admin-sidebar-bg:{$sBase};"
                . "--bs-secondary:{$sBase};--bs-secondary-rgb:{$sTriple};";
        }

        return $rules === [] ? '' : ':root{' . implode('', $rules) . '}';
    }
}

if (! function_exists('course_price_label')) {
    /**
     * "Free", the formatted selling price, or empty string for unpriced external/affiliate courses.
     *
     * @param array<string, mixed> $course Needs access_type, price, sale_price
     */
    function course_price_label(array $course, string $currency): string
    {
        if (($course['access_type'] ?? 'free') === 'free') {
            return 'Free';
        }

        $effective = model(\App\Models\CourseModel::class)->effectivePrice($course);

        if (($course['access_type'] ?? '') === \App\Models\CourseModel::ACCESS_EXTERNAL && $effective <= 0.0) {
            return '';
        }

        return format_money($effective, $currency);
    }
}

if (! function_exists('course_on_sale')) {
    /**
     * @param array<string, mixed> $course
     */
    function course_on_sale(array $course): bool
    {
        return in_array($course['access_type'] ?? 'free', ['paid', 'external'], true)
            && isset($course['sale_price']) && $course['sale_price'] !== ''
            && (float) $course['sale_price'] > 0
            && (float) $course['sale_price'] < (float) ($course['price'] ?? 0);
    }
}

if (! function_exists('count_label')) {
    /**
     * "1 lesson", "3 lessons".
     */
    function count_label(int $count, string $singular, ?string $pluralForm = null): string
    {
        return number_format($count) . ' ' . ($count === 1 ? $singular : ($pluralForm ?? $singular . 's'));
    }
}

if (! function_exists('status_badge')) {
    /**
     * Renders a Bootstrap badge for a known status value (escaped).
     */
    function status_badge(?string $status): string
    {
        $status = (string) $status;
        $map    = [
            'active'     => 'success',
            'published'  => 'success',
            'paid'       => 'success',
            'captured'   => 'success',
            'completed'  => 'success',
            'authorized' => 'info',
            'created'    => 'light border',
            'free'       => 'info',
            'external'   => 'primary',
            'purchase'   => 'primary',
            'new'        => 'primary',
            'read'       => 'secondary',
            'manual'     => 'secondary',
            'draft'      => 'secondary',
            'pending'    => 'warning',
            'inactive'   => 'secondary',
            'archived'   => 'dark',
            'suspended'  => 'danger',
            'revoked'    => 'danger',
            'failed'     => 'danger',
            'cancelled'  => 'danger',
            'refunded'   => 'warning',
        ];
        $variant = $map[$status] ?? 'secondary';

        return '<span class="badge rounded-pill text-bg-' . $variant . ' fw-medium text-capitalize">'
            . esc($status !== '' ? $status : 'unknown')
            . '</span>';
    }
}

if (! function_exists('vendor_logo')) {
    /**
     * MG icon that opens the vendor website in a new tab.
     */
    function vendor_logo(int $size = 32): string
    {
        $mgv = config(\Config\MGV::class);
        $url = rtrim($mgv->vendorUrl !== '' ? $mgv->vendorUrl : 'https://madhumaglobal.com', '/') . '/';

        return '<a href="' . esc($url, 'attr') . '" target="_blank" rel="noopener noreferrer" aria-label="MG website" data-vendor-logo class="d-inline-flex flex-shrink-0 align-middle">'
            . '<img src="' . esc(base_url('assets/brand/mg-favicon.png'), 'attr') . '" alt="" width="' . $size . '" height="' . $size . '">'
            . '</a>';
    }
}

if (! function_exists('is_vendor_name')) {
    /**
     * Whether a displayed name refers to the vendor, so the MG icon can stand in for it.
     */
    function is_vendor_name(string $name): bool
    {
        $name   = strtolower(trim($name));
        $vendor = strtolower(trim(config(\Config\MGV::class)->vendorName));

        return $name !== '' && (str_starts_with($name, 'madhuma global') || $name === $vendor);
    }
}
