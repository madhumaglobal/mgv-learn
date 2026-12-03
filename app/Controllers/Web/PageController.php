<?php

namespace App\Controllers\Web;

use App\Controllers\BaseController;
use App\Models\CourseModel;
use App\Models\PageModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * About, Contact, and admin-managed pages.
 */
class PageController extends BaseController
{
    private const CONTACT_MAX_PER_IP = 5;
    private const CONTACT_DECAY      = 3600;

    public function about(): string
    {
        $pageSettings = $this->settings->all();

        return $this->render('web/pages/about', [
            'pageTitle'        => 'About',
            'activeNav'        => 'about',
            'about'            => $pageSettings,
            'aboutContent'     => (string) ($pageSettings['about_content'] ?? ''),
            'storyImageUrl'    => site_asset_url($this->settings->aboutStoryImage()),
            'stats'            => model(CourseModel::class)->publicStats(),
            'showTestimonials' => ($pageSettings['about_show_testimonials'] ?? '1') === '1',
        ]);
    }

    /**
     * A custom page created in Admin → Pages. Drafts are not public.
     */
    public function show(string $slug): string
    {
        $page = model(PageModel::class)->findPublishedBySlug($slug);

        if ($page === null) {
            throw PageNotFoundException::forPageNotFound('Page not found.');
        }

        return $this->render('web/pages/show', [
            'pageTitle'        => (string) $page['title'],
            'metaDescription'  => trim((string) ($page['meta_description'] ?? '')),
            'activeNav'        => 'page:' . $page['slug'],
            'page'             => $page,
            'showTestimonials' => (int) ($page['show_testimonials'] ?? 1) === 1,
        ]);
    }

    public function contact(): string
    {
        $subject = '';
        $slug    = (string) $this->request->getGet('course');

        if ($slug !== '' && ($course = model(CourseModel::class)->findPublishedBySlug($slug)) !== null) {
            $subject = 'Access to “' . $course['title'] . '”';
        }

        $contact = $this->settings->all();

        return $this->render('web/pages/contact', [
            'pageTitle'        => 'Contact',
            'activeNav'        => 'contact',
            'contact'          => $contact,
            'supportEmail'     => service('contact')->supportEmail(),
            'defaultSubject'   => mb_substr($subject, 0, 150),
            'showTestimonials' => ($contact['contact_show_testimonials'] ?? '1') === '1',
        ]);
    }

    public function sendContact(): RedirectResponse
    {
        $formUrl = url_to('web.contact');

        $post = array_map(
            static fn ($value): string => is_string($value) ? trim($value) : '',
            (array) $this->request->getPost(['name', 'email', 'subject', 'message', 'website'])
        );

        // Honeypot: the field is hidden from people, so only bots fill it in.
        if (($post['website'] ?? '') !== '') {
            return redirect()->to($formUrl)->with('success', 'Thanks — your message has been sent.');
        }

        $limiter  = service('rateLimiter');
        $limitKey = 'contact:ip:' . $this->request->getIPAddress();

        if ($limiter->tooManyAttempts($limitKey, self::CONTACT_MAX_PER_IP)) {
            return $this->redirectWithInput($formUrl, [], 'You have sent several messages recently. Please try again later.');
        }

        $singleLine = 'regex_match[/^[^\r\n]*$/]';
        $rules      = [
            'name'    => ['label' => 'Name', 'rules' => "required|string|min_length[2]|max_length[100]|{$singleLine}"],
            'email'   => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[191]'],
            'subject' => ['label' => 'Subject', 'rules' => "permit_empty|string|max_length[150]|{$singleLine}"],
            'message' => ['label' => 'Message', 'rules' => 'required|string|min_length[10]|max_length[5000]'],
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($formUrl);
        }

        $limiter->hit($limitKey, self::CONTACT_DECAY);
        $data = $this->validator->getValidated();

        try {
            $userId = $this->auth->id();

            service('contact')->submit([
                'name'    => (string) $data['name'],
                'email'   => strtolower((string) $data['email']),
                'subject' => (string) ($data['subject'] ?? ''),
                'message' => (string) $data['message'],
            ], $userId !== null ? (int) $userId : null, $this->request->getIPAddress());
        } catch (\Throwable $e) {
            log_message('error', 'Contact enquiry could not be saved: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'Your message could not be sent. Please try again later.');
        }

        return redirect()->to($formUrl)->with('success', 'Thanks — your message has been sent. We will reply to ' . strtolower((string) $data['email']) . '.');
    }
}
