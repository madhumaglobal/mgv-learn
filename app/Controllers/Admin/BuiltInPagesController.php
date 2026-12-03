<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\UploadException;
use App\Libraries\UploadStorage;
use App\Services\SiteNavigation;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Admin → Pages: edit built-in About and Contact page sections and content.
 */
class BuiltInPagesController extends BaseController
{
    public function about(): string
    {
        $storage = service('uploadStorage');

        return $this->render('admin/pages/about', [
            'pageTitle'       => 'About page',
            'pageSubtitle'    => 'Edit the heading, text, story image, buttons, and sections on the About page.',
            'activeNav'       => 'pages',
            'values'          => $this->settings->all(),
            'storyImageUrl'   => site_asset_url($this->settings->aboutStoryImage()),
            'storyImageMaxKb' => $storage->thumbnailMaxKb(),
        ]);
    }

    public function updateAbout(): RedirectResponse
    {
        $formUrl = url_to('admin.pages.about');
        $rawPost = (array) $this->request->getPost();
        $saved   = $this->settings->all();

        $textFields = [
            'about_hero_eyebrow'        => ['Hero eyebrow', 60, true],
            'about_hero_title'          => ['Page heading', 120, true],
            'about_hero_subtitle'       => ['Page subtitle', 250, true],
            'about_story_title'         => ['Story heading', 100, true],
            'about_content'             => ['Main content', 5000, false],
            'about_primary_cta_label'   => ['Primary button label', 50, true],
            'about_secondary_cta_label' => ['Secondary button label', 50, true],
            'about_sidebar_title'       => ['Sidebar heading', 100, true],
            'about_highlight_1_title'   => ['Highlight 1 title', 80, true],
            'about_highlight_1_text'    => ['Highlight 1 description', 220, false],
            'about_highlight_2_title'   => ['Highlight 2 title', 80, true],
            'about_highlight_2_text'    => ['Highlight 2 description', 220, false],
            'about_highlight_3_title'   => ['Highlight 3 title', 80, true],
            'about_highlight_3_text'    => ['Highlight 3 description', 220, false],

            'about_mission_eyebrow'     => ['Mission section eyebrow', 60, true],
            'about_mission_title'       => ['Mission section heading', 120, true],
            'about_mission_card_title'  => ['Mission card title', 80, true],
            'about_mission_card_text'   => ['Mission card text', 400, false],
            'about_vision_card_title'   => ['Vision card title', 80, true],
            'about_vision_card_text'    => ['Vision card text', 400, false],

            'about_values_eyebrow'      => ['Values section eyebrow', 60, true],
            'about_values_title'        => ['Values section heading', 120, true],
            'about_values_subtitle'     => ['Values section subtitle', 250, false],
            'about_value_1_title'       => ['Principle 1 title', 80, true],
            'about_value_1_text'        => ['Principle 1 description', 220, false],
            'about_value_2_title'       => ['Principle 2 title', 80, true],
            'about_value_2_text'        => ['Principle 2 description', 220, false],
            'about_value_3_title'       => ['Principle 3 title', 80, true],
            'about_value_3_text'        => ['Principle 3 description', 220, false],
            'about_value_4_title'       => ['Principle 4 title', 80, true],
            'about_value_4_text'        => ['Principle 4 description', 220, false],

            'about_cta_title'           => ['Bottom CTA heading', 120, true],
            'about_cta_text'            => ['Bottom CTA subtitle', 250, false],
            'about_cta_button_label'    => ['Bottom CTA primary button label', 50, true],
            'about_cta_secondary_label' => ['Bottom CTA secondary button label', 50, true],
        ];

        $urlFields = [
            'about_primary_cta_url'   => 'Primary button link',
            'about_secondary_cta_url' => 'Secondary button link',
            'about_cta_button_url'    => 'Bottom CTA primary button link',
            'about_cta_secondary_url' => 'Bottom CTA secondary button link',
        ];

        $toggleFields = ['about_show_sidebar', 'about_show_stats', 'about_show_mission', 'about_show_values', 'about_show_cta', 'about_show_testimonials'];

        $post  = [];
        $rules = [];

        foreach ($textFields as $key => [$label, $maxLen, $singleLine]) {
            $post[$key] = array_key_exists($key, $rawPost)
                ? $this->cleanText($rawPost[$key])
                : (string) ($saved[$key] ?? '');

            $rule = 'permit_empty|string|max_length[' . $maxLen . ']';
            if ($singleLine) {
                $rule .= '|regex_match[/^[^\n]*$/]';
            }

            $rules[$key] = ['label' => $label, 'rules' => $rule];
        }

        foreach ($urlFields as $key => $label) {
            $post[$key]  = array_key_exists($key, $rawPost) ? trim((string) $rawPost[$key]) : (string) ($saved[$key] ?? '');
            $rules[$key] = ['label' => $label, 'rules' => 'permit_empty|string|max_length[255]'];
        }

        foreach ($toggleFields as $key) {
            $post[$key] = array_key_exists($key, $rawPost)
                ? (($rawPost[$key] ?? '0') === '1' ? '1' : '0')
                : (string) ($saved[$key] ?? '1');
            $rules[$key] = ['label' => $key, 'rules' => 'required|in_list[0,1]'];
        }

        $storage    = service('uploadStorage');
        $storyImage = $this->submittedFile('about_story_image');
        $fileErrors = [];

        if ($storyImage !== null && $storyImage->getError() !== UPLOAD_ERR_OK) {
            $fileErrors['about_story_image'] = UploadStorage::describeError($storyImage, 'story image', $storage->thumbnailMaxKb());
        } elseif ($storyImage !== null) {
            $maxKb                      = $storage->thumbnailMaxKb();
            $maxDim                     = $storage->thumbnailMaxDimension();
            $rules['about_story_image'] = [
                'label'  => 'Story image',
                'rules'  => "is_image[about_story_image]|mime_in[about_story_image,image/jpeg,image/png,image/webp]|ext_in[about_story_image,jpg,jpeg,png,webp]|max_size[about_story_image,{$maxKb}]|max_dims[about_story_image,{$maxDim},{$maxDim}]",
                'errors' => [
                    'is_image' => 'The story image must be a JPG, PNG, or WebP image.',
                    'mime_in'  => 'The story image must be a JPG, PNG, or WebP image.',
                    'ext_in'   => 'The story image must be a JPG, PNG, or WebP image.',
                    'max_size' => 'The story image must be ' . UploadStorage::formatKb($maxKb) . ' or smaller.',
                    'max_dims' => "The story image must be at most {$maxDim}×{$maxDim} pixels.",
                ],
            ];
        }

        $errors = $this->validateData($post, $rules) ? [] : $this->validator->getErrors();
        $errors = array_merge($errors, $fileErrors);

        foreach ($urlFields as $key => $label) {
            if (! isset($errors[$key]) && $post[$key] !== '' && SiteNavigation::safeUrl($post[$key]) === null) {
                $errors[$key] = 'Enter a full http(s):// address, a path such as /courses, a mailto: link, or a tel: link.';
            }
        }

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $validated = $this->validator->getValidated();
        unset($validated['about_story_image']);

        $oldImage  = $this->settings->aboutStoryImage();
        $newImage  = null;
        $deleteOld = null;

        try {
            if ($storyImage !== null) {
                $newImage                       = $storage->storeSiteImage($storyImage);
                $validated['about_story_image'] = $newImage;
                $deleteOld                      = $oldImage;
            } elseif (($rawPost['remove_about_story_image'] ?? '0') === '1' && $oldImage !== null) {
                $validated['about_story_image'] = '';
                $deleteOld                      = $oldImage;
            }
        } catch (UploadException $e) {
            if ($newImage !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newImage);
            }

            return $this->redirectWithInput($formUrl, ['about_story_image' => $e->getMessage()]);
        }

        try {
            $this->settings->save($validated);
        } catch (Throwable $e) {
            if ($newImage !== null) {
                $storage->delete(UploadStorage::SITE_BRANDING, $newImage);
            }

            log_message('error', 'Saving About page content failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'About page content could not be saved. Please try again.');
        }

        if ($deleteOld !== null) {
            $storage->delete(UploadStorage::SITE_BRANDING, $deleteOld);
        }

        return redirect()->to($formUrl)->with('success', 'About page saved.');
    }

    public function contact(): string
    {
        return $this->render('admin/pages/contact', [
            'pageTitle'    => 'Contact page',
            'pageSubtitle' => 'Edit the heading, form button, sidebar tips, and contact details on the Contact page.',
            'activeNav'    => 'pages',
            'values'       => $this->settings->all(),
        ]);
    }

    public function updateContact(): RedirectResponse
    {
        $formUrl = url_to('admin.pages.contact');
        $rawPost = (array) $this->request->getPost();
        $saved   = $this->settings->all();

        $textFields = [
            'contact_hero_title'    => ['Page heading', 120, true],
            'contact_hero_subtitle' => ['Page subtitle', 250, false],
            'contact_submit_label'  => ['Submit button label', 50, true],
            'contact_sidebar_title' => ['Sidebar heading', 100, true],
            'contact_tip_1'         => ['Sidebar tip 1', 250, false],
            'contact_tip_2'         => ['Sidebar tip 2', 250, false],
            'contact_tip_3'         => ['Sidebar tip 3', 250, false],
            'contact_email_prefix'  => ['Email label', 80, true],
            'contact_phone_label'   => ['Phone label', 40, true],
        ];

        $post  = [];
        $rules = [];

        foreach ($textFields as $key => [$label, $maxLen, $singleLine]) {
            $post[$key] = array_key_exists($key, $rawPost)
                ? $this->cleanText($rawPost[$key])
                : (string) ($saved[$key] ?? '');

            $rule = 'permit_empty|string|max_length[' . $maxLen . ']';
            if ($singleLine) {
                $rule .= '|regex_match[/^[^\n]*$/]';
            }

            $rules[$key] = ['label' => $label, 'rules' => $rule];
        }

        $post['contact_show_sidebar'] = array_key_exists('contact_show_sidebar', $rawPost)
            ? (($rawPost['contact_show_sidebar'] ?? '0') === '1' ? '1' : '0')
            : (string) ($saved['contact_show_sidebar'] ?? '1');
        $rules['contact_show_sidebar'] = ['label' => 'Show sidebar', 'rules' => 'required|in_list[0,1]'];

        $post['contact_show_testimonials'] = array_key_exists('contact_show_testimonials', $rawPost)
            ? (($rawPost['contact_show_testimonials'] ?? '0') === '1' ? '1' : '0')
            : (string) ($saved['contact_show_testimonials'] ?? '1');
        $rules['contact_show_testimonials'] = ['label' => 'Show testimonials', 'rules' => 'required|in_list[0,1]'];

        $post['support_email'] = array_key_exists('support_email', $rawPost)
            ? trim((string) $rawPost['support_email'])
            : (string) ($saved['support_email'] ?? '');
        $rules['support_email'] = ['label' => 'Contact email', 'rules' => 'permit_empty|valid_email|max_length[191]'];

        $post['contact_phone'] = array_key_exists('contact_phone', $rawPost)
            ? trim((string) $rawPost['contact_phone'])
            : (string) ($saved['contact_phone'] ?? '');
        $rules['contact_phone'] = [
            'label'  => 'Contact phone',
            'rules'  => 'permit_empty|max_length[30]|regex_match[/^[0-9+\-\s().]{5,30}$/]',
            'errors' => ['regex_match' => 'Use 5–30 characters: digits, spaces, +, -, or parentheses.'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl, $this->validator->getErrors());
        }

        try {
            $this->settings->save($this->validator->getValidated());
        } catch (Throwable $e) {
            log_message('error', 'Saving Contact page content failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'Contact page content could not be saved. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Contact page saved.');
    }

    private function cleanText(mixed $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
    }

    private function submittedFile(string $field): ?UploadedFile
    {
        $file = $this->request->getFile($field);

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $file;
    }
}
