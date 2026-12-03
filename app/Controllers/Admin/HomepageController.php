<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\SettingsService;
use App\Services\SiteNavigation;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Admin → Homepage: manage all homepage sections, visibility toggles, and text.
 */
class HomepageController extends BaseController
{
    private const TOGGLE_KEYS = [
        'home_show_stats',
        'home_hero_show_course',
        'home_show_featured',
        'home_show_recent',
        'home_show_why',
        'home_show_how',
        'home_show_cta',
        'home_show_testimonials',
    ];

    private const URL_KEYS = [
        'home_hero_cta_url'      => 'Hero primary button link',
        'home_cta_button_url'    => 'Bottom CTA primary button link',
        'home_cta_secondary_url' => 'Bottom CTA secondary button link',
    ];

    public function index(): string
    {
        return $this->render('admin/homepage/index', [
            'pageTitle'    => 'Homepage',
            'pageSubtitle' => 'Edit every section, heading, text block, button, and visibility toggle on the homepage.',
            'activeNav'    => 'pages',
            'values'       => $this->settings->all(),
        ]);
    }

    public function update(): RedirectResponse
    {
        $formUrl = url_to('admin.homepage');
        $rawPost = (array) $this->request->getPost();
        $saved   = $this->settings->all();

        $textFields = [
            // Hero
            'home_hero_eyebrow'        => ['Hero eyebrow', 80, true],
            'hero_title'               => ['Hero headline', 120, true],
            'hero_subtitle'            => ['Hero introduction', null, false],
            'home_hero_cta_label'      => ['Hero primary button label', 50, true],
            'home_hero_trust_note'     => ['Hero highlights description', 220, false],
            'home_hero_showcase_label' => ['Showcase badge label', 50, true],
            'home_hero_panel_1_title'  => ['Fallback highlight 1 title', 80, true],
            'home_hero_panel_1_text'   => ['Fallback highlight 1 text', 200, false],
            'home_hero_panel_2_title'  => ['Fallback highlight 2 title', 80, true],
            'home_hero_panel_2_text'   => ['Fallback highlight 2 text', 200, false],
            'home_hero_panel_3_title'  => ['Fallback highlight 3 title', 80, true],
            'home_hero_panel_3_text'   => ['Fallback highlight 3 text', 200, false],

            // Stats bar
            'home_stat_3_text'         => ['Stats bar item 3', 80, true],
            'home_stat_4_text'         => ['Stats bar item 4', 80, true],

            // Featured courses
            'home_featured_eyebrow'    => ['Featured section eyebrow', 60, true],
            'home_featured_title'      => ['Featured section heading', 120, true],
            'home_featured_subtitle'   => ['Featured section subtitle', 200, false],
            'home_featured_button'     => ['Featured section button label', 50, true],

            // Recently published
            'home_recent_eyebrow'      => ['Recent section eyebrow', 60, true],
            'home_recent_title'        => ['Recent section heading', 120, true],
            'home_recent_subtitle'     => ['Recent section subtitle', 200, false],
            'home_recent_button'       => ['Recent section button label', 50, true],

            // Empty catalog state
            'home_empty_title'         => ['Empty catalog heading', 120, true],
            'home_empty_text'          => ['Empty catalog text', 250, false],

            // Features / Why learn here
            'home_why_eyebrow'         => ['Features eyebrow', 60, true],
            'home_why_title'           => ['Features heading', 120, true],
            'home_why_subtitle'        => ['Features subtitle', 250, false],
            'home_why_1_title'         => ['Feature 1 title', 80, true],
            'home_why_1_text'          => ['Feature 1 text', 220, false],
            'home_why_2_title'         => ['Feature 2 title', 80, true],
            'home_why_2_text'          => ['Feature 2 text', 220, false],
            'home_why_3_title'         => ['Feature 3 title', 80, true],
            'home_why_3_text'          => ['Feature 3 text', 220, false],
            'home_why_4_title'         => ['Feature 4 title', 80, true],
            'home_why_4_text'          => ['Feature 4 text', 220, false],

            // How it works
            'home_how_eyebrow'         => ['How it works eyebrow', 60, true],
            'home_how_title'           => ['How it works heading', 120, true],
            'home_how_1_title'         => ['Step 1 title', 80, true],
            'home_how_1_text'          => ['Step 1 text', 220, false],
            'home_how_2_title'         => ['Step 2 title', 80, true],
            'home_how_2_text'          => ['Step 2 text', 220, false],
            'home_how_3_title'         => ['Step 3 title', 80, true],
            'home_how_3_text'          => ['Step 3 text', 220, false],

            // Bottom CTA banner
            'home_cta_title'           => ['Bottom CTA heading', 120, true],
            'home_cta_text'            => ['Bottom CTA text', 250, false],
            'home_cta_button_label'    => ['Bottom CTA primary button label', 50, true],
            'home_cta_secondary_label' => ['Bottom CTA secondary button label', 50, true],
        ];

        for ($i = 1; $i <= SettingsService::HERO_TRUST_MAX; $i++) {
            $textFields['home_hero_trust_' . $i]             = ['Hero highlight ' . $i, null, true];
            $textFields['home_hero_trust_' . $i . '_value']  = ['Hero highlight ' . $i . ' number', 20, true];
        }

        $post  = [];
        $rules = [];

        foreach ($textFields as $key => [$label, $maxLen, $singleLine]) {
            $post[$key] = array_key_exists($key, $rawPost)
                ? $this->cleanText($rawPost[$key])
                : (string) ($saved[$key] ?? '');

            $rule = 'permit_empty|string' . ($maxLen !== null ? '|max_length[' . $maxLen . ']' : '');
            if ($singleLine) {
                $rule .= '|regex_match[/^[^\n]*$/]';
            }

            $rules[$key] = ['label' => $label, 'rules' => $rule];
        }

        foreach (self::TOGGLE_KEYS as $key) {
            $post[$key] = array_key_exists($key, $rawPost)
                ? (($rawPost[$key] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved[$key] ?? '0');

            $rules[$key] = ['label' => $key, 'rules' => 'required|in_list[0,1]'];
        }

        foreach (self::URL_KEYS as $key => $label) {
            $post[$key] = array_key_exists($key, $rawPost)
                ? trim((string) $rawPost[$key])
                : (string) ($saved[$key] ?? '');

            $rules[$key] = ['label' => $label, 'rules' => 'permit_empty|string|max_length[255]'];
        }

        $errors = $this->validateData($post, $rules) ? [] : $this->validator->getErrors();

        foreach (self::URL_KEYS as $key => $label) {
            if (! isset($errors[$key]) && $post[$key] !== '' && SiteNavigation::safeUrl($post[$key]) === null) {
                $errors[$key] = 'Enter a full http(s):// address, a path such as /courses, a mailto: link, or a tel: link.';
            }
        }

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        try {
            $this->settings->save($this->validator->getValidated());
        } catch (Throwable $e) {
            log_message('error', 'Saving homepage content failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'Homepage content could not be saved. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Homepage content saved.');
    }

    private function cleanText(mixed $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
    }
}
