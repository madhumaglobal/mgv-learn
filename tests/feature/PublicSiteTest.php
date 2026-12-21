<?php

use App\Models\ContactMessageModel;
use App\Models\CourseModel;
use App\Models\LessonModel;
use App\Models\SettingModel;
use App\Services\SettingsService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * Homepage, catalog, course pages, preview lessons, About and Contact.
 *
 * @internal
 */
final class PublicSiteTest extends FeatureTestCase
{
    use CourseFixtures;

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
        $this->withSession([]);
    }

    // ------------------------------------------------------------------
    // Homepage
    // ------------------------------------------------------------------

    public function testHomepageListsFeaturedCoursesOnlyAndHidesRecentlyPublished(): void
    {
        $this->publishedCourse(['title' => 'Featured Flight School', 'is_featured' => 1]);
        $this->publishedCourse(['title' => 'Fresh Fundamentals']);
        $this->createCourse($this->admin, ['title' => 'Secret Draft Course', 'is_featured' => 1]);
        $this->createCourse($this->admin, ['title' => 'Retired Archive Course', 'status' => CourseModel::STATUS_ARCHIVED, 'is_featured' => 1]);

        $result = $this->get('/');

        $result->assertOK();
        $result->assertSee('Featured courses');
        $result->assertSee('Featured Flight School');
        $result->assertDontSee('Recently published'); // Section is hidden for now.
        $result->assertDontSee('Fresh Fundamentals');
        $result->assertDontSee('Secret Draft Course');
        $result->assertDontSee('Retired Archive Course');
        $result->assertSee('<strong>2</strong> courses');
    }

    public function testHomepageWithoutPublishedCoursesShowsEmptyState(): void
    {
        $this->createCourse($this->admin, ['title' => 'Unfinished Draft']);

        $result = $this->get('/');

        $result->assertOK();
        $result->assertSee('New courses are on the way');
        $result->assertDontSee('Unfinished Draft');
        $result->assertDontSee('Featured courses');
    }

    public function testBrandingSettingsChangeTheHomepageAndAreEscaped(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'Sky <Academy>',
            'site_tagline'         => 'Learn to fly',
            'default_currency'     => 'INR',
            'support_email'        => '',
            'registration_enabled' => '1',
            'brand_color'          => '#AA3300',
            'hero_title'           => 'Take <b>off</b> today',
            'hero_subtitle'        => 'Short lessons <script>alert(1)</script>',
            'about_content'        => "First paragraph.\n\nSecond paragraph.",
        ])->assertSessionHas('success', 'Settings saved.');

        $this->assertSame('#aa3300', service('siteSettings')->get('brand_color'));

        $this->withSession([]);
        $home = $this->get('/');

        $home->assertSee('Sky &lt;Academy&gt;');
        $home->assertSee('Take &lt;b&gt;off&lt;/b&gt; today');
        $home->assertSee('Short lessons &lt;script&gt;alert(1)&lt;/script&gt;');
        $home->assertDontSee('<script>alert(1)</script>');
        $home->assertSee('--mgv-primary:#aa3300');

        $about = $this->get('/about');
        $about->assertOK();
        $about->assertSee('First paragraph.');
        $about->assertSee('Second paragraph.');
    }

    public function testAdminCanShowAFixedTopStrip(): void
    {
        $home = $this->get('/');
        $home->assertOK();
        $home->assertDontSee('mgv-top-strip');

        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'USD',
            'registration_enabled' => '1',
            'top_strip_enabled'    => '1',
            'top_strip_text'       => 'New batch starts <Monday>',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->withSession([]);
        foreach (['/', '/courses', '/about', '/login'] as $path) {
            $page = $this->get($path);
            $page->assertOK();
            $html = (string) $page->getBody();
            $page->assertSee('mgv-top-strip--fixed');
            $page->assertSee('New batch starts &lt;Monday&gt;');
            $page->assertDontSee('New batch starts <Monday>');

            if ($path !== '/login') {
                $stripPos  = strpos($html, 'mgv-top-strip');
                $headerPos = strpos($html, 'mgv-site-header--fixed');
                $this->assertIsInt($stripPos);
                $this->assertIsInt($headerPos);
                $this->assertLessThan($stripPos, $headerPos, "Fixed strip must stay inside the fixed header on {$path}");
                $this->assertStringContainsString('mgv-site-header-spacer', $html);
            }
        }

        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'USD',
            'registration_enabled' => '1',
            'top_strip_enabled'    => '1',
            'top_strip_fixed'      => '0',
            'top_strip_text'       => 'New batch starts <Monday>',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->withSession([]);
        $scrolling = $this->get('/');
        $scrolling->assertOK();
        $scrolling->assertSee('New batch starts &lt;Monday&gt;');
        $scrolling->assertDontSee('mgv-top-strip--fixed');
        $scrollHtml = (string) $scrolling->getBody();
        $stripPos   = strpos($scrollHtml, 'mgv-top-strip');
        $headerPos  = strpos($scrollHtml, '<header class="mgv-site-header sticky-top">');
        $this->assertIsInt($stripPos);
        $this->assertIsInt($headerPos);
        $this->assertLessThan($headerPos, $stripPos);

        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'USD',
            'registration_enabled' => '1',
            'top_strip_enabled'    => '0',
            'top_strip_text'       => 'New batch starts Monday',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->withSession([]);
        $hidden = $this->get('/');
        $hidden->assertOK();
        $hidden->assertDontSee('mgv-top-strip');
        $hidden->assertDontSee('New batch starts Monday');
    }

    public function testTopStripLinksStayVisibleAndSafe(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'USD',
            'registration_enabled' => '1',
            'top_strip_enabled'    => '1',
            'top_strip_text'       => 'Apply at https://example.com/join or <a href="https://example.com/details" onclick="alert(1)">details</a>.',
        ])->assertSessionHas('success', 'Settings saved.');

        $this->withSession([]);
        $page = $this->get('/');
        $page->assertOK();
        $html = (string) $page->getBody();

        $this->assertStringContainsString('href="https://example.com/join"', $html);
        $this->assertStringContainsString('href="https://example.com/details"', $html);
        $this->assertStringContainsString('>details</a>', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('.mgv-top-strip a:any-link', file_get_contents(FCPATH . 'assets/css/mgv.css'));
    }

    public function testInvalidBrandColorIsRejected(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'            => 'MGV Learn',
            'default_currency'     => 'USD',
            'registration_enabled' => '1',
            'brand_color'          => 'red; } body { display:none',
        ])->assertRedirectTo(url_to('admin.settings'));

        $this->assertArrayHasKey('brand_color', session('_ci_validation_errors'));
        $this->assertSame(SettingsService::DEFAULT_BRAND_COLOR, service('siteSettings')->brandColor());
    }

    // ------------------------------------------------------------------
    // Catalog
    // ------------------------------------------------------------------

    public function testCatalogSearchFilterAndSort(): void
    {
        $this->publishedCourse(['title' => 'Alpha PHP Basics']);
        $this->publishedCourse(['title' => 'Beta Design Systems', 'access_type' => 'paid', 'price' => '50.00', 'sale_price' => '20.00']);
        $this->publishedCourse(['title' => 'Gamma Data Skills', 'access_type' => 'paid', 'price' => '30.00']);
        $this->createCourse($this->admin, ['title' => 'Delta Hidden Draft']);

        $all = $this->get('/courses');
        $all->assertOK();
        $all->assertSee('Alpha PHP Basics');
        $all->assertSee('Beta Design Systems');
        $all->assertSee('Gamma Data Skills');
        $all->assertDontSee('Delta Hidden Draft');

        $search = $this->get('/courses?q=design');
        $search->assertSee('Beta Design Systems');
        $search->assertDontSee('Alpha PHP Basics');

        $free = $this->get('/courses?access=free');
        $free->assertSee('Alpha PHP Basics');
        $free->assertDontSee('Gamma Data Skills');

        $paid = $this->get('/courses?access=paid');
        $paid->assertDontSee('Alpha PHP Basics');
        $paid->assertSee('Gamma Data Skills');

        $cheapest = (string) $this->get('/courses?sort=price_low')->response()->getBody();
        $this->assertOrder($cheapest, ['Alpha PHP Basics', 'Beta Design Systems', 'Gamma Data Skills']);

        $priciest = (string) $this->get('/courses?sort=price_high')->response()->getBody();
        $this->assertOrder($priciest, ['Gamma Data Skills', 'Beta Design Systems', 'Alpha PHP Basics']);

        $this->get('/courses?sort=DROP+TABLE&access=everything')->assertOK();

        $none = $this->get('/courses?q=' . urlencode('<script>nothing</script>'));
        $none->assertSee('No courses match your search');
        $none->assertDontSee('<script>nothing</script>');
    }

    // ------------------------------------------------------------------
    // Course detail
    // ------------------------------------------------------------------

    public function testCourseDetailShowsCurriculumPreviewsAndFreeEnrollAction(): void
    {
        $course  = $this->publishedCourse(['title' => 'Navigation 101', 'description' => 'Learn to read charts.']);
        $section = $this->createSection($course, 'Charts & Maps');
        $preview = $this->createLesson($section, ['title' => 'Reading a Chart', 'is_preview' => 1, 'duration' => 300]);
        $this->createLesson($section, ['title' => 'Plotting a Course']);
        $this->createLesson($section, ['title' => 'Unreleased Lesson', 'status' => LessonModel::STATUS_DRAFT]);

        $result = $this->get("/courses/{$course['slug']}");

        $result->assertOK();
        $result->assertSee('Navigation 101');
        $result->assertSee('Learn to read charts.');
        $result->assertSee('Charts &amp; Maps');
        $result->assertSee('Reading a Chart');
        $result->assertSee('Plotting a Course');
        $result->assertSee('Free preview');
        $result->assertSee(url_to('web.courses.lesson', $course['slug'], $preview['id']));
        $result->assertSee('Locked: enroll to unlock');
        $result->assertDontSee('Unreleased Lesson');
        $result->assertSee('2 lessons');
        $result->assertSee('Enroll for free');
        $result->assertSee(url_to('student.enroll.start', $course['slug']));
    }

    public function testPaidCourseHasNoFakeCheckoutButton(): void
    {
        $course = $this->publishedCourse(['title' => 'Pro Piloting', 'access_type' => 'paid', 'price' => '99.00', 'sale_price' => '79.00']);
        service('siteSettings')->save(['support_email' => '']);
        config(Email::class)->fromEmail = '';

        $result = $this->get("/courses/{$course['slug']}");

        $result->assertOK();
        $result->assertSee('Online checkout is not available right now');
        $result->assertDontSee('Enroll for free');

        // The contact form always works (enquiries are saved in the admin inbox), so it is always offered.
        $result->assertSee('Contact us to purchase');
        $result->assertSee(url_to('web.contact') . '?course=' . $course['slug']);
    }

    public function testUnpublishedOrUnknownCoursesAreNotPublic(): void
    {
        $draft    = $this->createCourse($this->admin, ['status' => CourseModel::STATUS_DRAFT]);
        $archived = $this->createCourse($this->admin, ['status' => CourseModel::STATUS_ARCHIVED]);

        foreach (["/courses/{$draft['slug']}", "/courses/{$archived['slug']}", '/courses/no-such-course', '/courses/..%2F..%2Fenv'] as $url) {
            try {
                $this->get($url);
                $this->fail("{$url} should not be public.");
            } catch (PageNotFoundException) {
            }
        }

        $this->get('/courses')->assertDontSee($draft['title']);
    }

    // ------------------------------------------------------------------
    // Preview lessons and files
    // ------------------------------------------------------------------

    public function testPreviewLessonsArePublicAndOtherLessonsRedirectToEnroll(): void
    {
        $course  = $this->publishedCourse();
        $section = $this->createSection($course);
        $preview = $this->createLesson($section, ['title' => 'Open Lesson', 'content' => 'Everyone can read this.', 'is_preview' => 1]);
        $locked  = $this->createLesson($section, ['title' => 'Members Lesson', 'content' => 'Members only content.']);
        $draft   = $this->createLesson($section, ['is_preview' => 1, 'status' => LessonModel::STATUS_DRAFT]);
        $other   = $this->createLesson($this->createSection($this->publishedCourse()), ['is_preview' => 1]);

        $open = $this->get("/courses/{$course['slug']}/lessons/{$preview['id']}");
        $open->assertOK();
        $open->assertSee('Everyone can read this.');
        $open->assertDontSee('Members only content.');

        $blocked = $this->get("/courses/{$course['slug']}/lessons/{$locked['id']}");
        $blocked->assertRedirectTo(url_to('web.courses.show', $course['slug']) . '#enroll');
        $blocked->assertSessionHas('info');

        foreach ([$draft['id'], $other['id'], 999999] as $lessonId) {
            try {
                $this->get("/courses/{$course['slug']}/lessons/{$lessonId}");
                $this->fail("Lesson {$lessonId} must not load through this course.");
            } catch (PageNotFoundException) {
            }
        }
    }

    public function testLessonPdfIsServedOnlyToVisitorsAllowedToOpenTheLesson(): void
    {
        $course   = $this->publishedCourse();
        $section  = $this->createSection($course);
        $preview  = $this->pdfLesson($section, ['title' => 'Free Workbook', 'is_preview' => 1]);
        $locked   = $this->pdfLesson($section, ['title' => 'Member Workbook']);
        $textOnly = $this->createLesson($section, ['is_preview' => 1]);

        $inline = $this->get("/courses/{$course['slug']}/lessons/{$preview['id']}/file");
        $inline->assertStatus(200);
        $inline->assertHeader('Content-Type', 'application/pdf');
        $inline->assertHeader('Cache-Control', 'private, no-store');
        $this->assertStringStartsWith('inline;', $inline->response()->getHeaderLine('Content-Disposition'));

        $download = $this->get("/courses/{$course['slug']}/lessons/{$preview['id']}/file?download=1");
        $download->assertStatus(200);
        $download->response()->buildHeaders(); // send() does this; tests never call send()
        $this->assertStringStartsWith('attachment;', $download->response()->getHeaderLine('Content-Disposition'));

        $this->get("/courses/{$course['slug']}/lessons/{$preview['id']}")->assertSee('Download PDF');

        foreach ([$locked['id'], $textOnly['id']] as $lessonId) {
            try {
                $this->get("/courses/{$course['slug']}/lessons/{$lessonId}/file");
                $this->fail("Lesson {$lessonId} file must not be served to guests.");
            } catch (PageNotFoundException) {
            }
        }

        $student = $this->createUser();

        try {
            $this->actingAs($student)->get("/courses/{$course['slug']}/lessons/{$locked['id']}/file");
            $this->fail('Signed-in students who are not enrolled must not get protected files.');
        } catch (PageNotFoundException) {
        }

        service('enrollments')->enrollFree((int) $student['id'], (int) $course['id']);

        $this->actingAs($student)->get("/courses/{$course['slug']}/lessons/{$locked['id']}/file")->assertStatus(200);
    }

    // ------------------------------------------------------------------
    // About and Contact
    // ------------------------------------------------------------------

    public function testContactFormIsShownEvenWithoutAnyEmailConfiguration(): void
    {
        config(Email::class)->fromEmail = '';
        service('siteSettings')->save(['support_email' => '']);

        $page = $this->get('/contact');
        $page->assertOK();
        $page->assertSee('Send message');
        $page->assertDontSee('Contact details are not available yet');
    }

    public function testContactFormDoesNotPrefillNameAndEmailForSignedInUsers(): void
    {
        $student = $this->createUser(['name' => 'Signed In Student', 'email' => 'signedin@example.com']);

        $body = $this->actingAs($student)->get('/contact')->getBody();

        // Name may appear in the account menu; the contact inputs must stay empty.
        $this->assertMatchesRegularExpression('/id="contact-name"[^>]*\svalue=""/', $body);
        $this->assertMatchesRegularExpression('/id="contact-email"[^>]*\svalue=""/', $body);
        $this->assertStringNotContainsString('signedin@example.com', $body);
    }

    public function testContactEnquiryIsSavedEvenWhenEmailIsNotConfigured(): void
    {
        config(Email::class)->fromEmail = '';
        service('siteSettings')->save(['support_email' => '']);
        Config\Services::injectMock('email', new MockEmail(config(Email::class)));

        $result = $this->post('/contact', $this->contactPost(['subject' => 'Hello there']));
        $result->assertRedirectTo(url_to('web.contact'));
        $result->assertSessionHas('success');

        $saved = model(ContactMessageModel::class)->findAll();

        $this->assertCount(1, $saved);
        $this->assertSame('Asha Rao', $saved[0]['name']);
        $this->assertSame('asha@example.com', $saved[0]['email']);
        $this->assertSame('Hello there', $saved[0]['subject']);
        $this->assertSame(ContactMessageModel::STATUS_NEW, $saved[0]['status']);
        $this->assertSame(ContactMessageModel::NOTIFY_SKIPPED, $saved[0]['notification_status']);
        $this->assertEmpty(service('email')->archive);
    }

    public function testContactFormSavesEnquiryAndEmailsSupportAddress(): void
    {
        $this->configureMail();
        $course = $this->publishedCourse(['title' => 'Weather Basics']);

        $form = $this->get('/contact?course=' . $course['slug']);
        $form->assertSee('Send message');
        $form->assertSee('Weather Basics'); // prefilled subject

        $result = $this->post('/contact', $this->contactPost(['subject' => 'Access to Weather Basics']));

        $result->assertRedirectTo(url_to('web.contact'));
        $result->assertSessionHas('success');

        $saved = model(ContactMessageModel::class)->findAll();
        $this->assertCount(1, $saved);
        $this->assertSame(ContactMessageModel::NOTIFY_SENT, $saved[0]['notification_status']);

        $archive = service('email')->archive;
        $this->assertNotEmpty($archive, 'Expected the contact email to be sent.');
        $this->assertStringContainsString('help@example.com', implode(',', (array) $archive['recipients']));
        $this->assertStringContainsString('Access to Weather Basics', (string) $archive['subject']);
        $this->assertStringContainsString('I would like to buy this course.', (string) $archive['body']);
        $this->assertStringContainsString('asha@example.com', (string) ($archive['headers']['Reply-To'] ?? ''));
    }

    public function testEnquiryAlertGoesToDedicatedAddressAndCanBeTurnedOff(): void
    {
        $this->configureMail();
        service('siteSettings')->save(['contact_notify_email' => 'owner@example.com']);

        $this->post('/contact', $this->contactPost());
        $this->assertStringContainsString('owner@example.com', implode(',', (array) service('email')->archive['recipients']));

        Config\Services::injectMock('email', new MockEmail(config(Email::class)));
        service('siteSettings')->save(['contact_notify' => '0']);

        $this->withSession([])->post('/contact', $this->contactPost(['message' => 'A second message that is long enough.']));

        $this->assertEmpty(service('email')->archive);
        $this->assertCount(2, model(ContactMessageModel::class)->findAll());
    }

    public function testFailedEmailAlertDoesNotLoseTheEnquiry(): void
    {
        $this->configureMail();
        $mock              = new MockEmail(config(Email::class));
        $mock->returnValue = false;
        Config\Services::injectMock('email', $mock);

        $this->post('/contact', $this->contactPost())->assertSessionHas('success');

        $saved = model(ContactMessageModel::class)->findAll();
        $this->assertCount(1, $saved);
        $this->assertSame(ContactMessageModel::NOTIFY_FAILED, $saved[0]['notification_status']);
    }

    public function testAutoReplyIsSentToVisitorWhenEnabled(): void
    {
        $this->configureMail();
        service('siteSettings')->save(['contact_autoreply' => '1']);

        $this->post('/contact', $this->contactPost());

        // The mock keeps the most recent message: the acknowledgement to the visitor.
        $archive = service('email')->archive;
        $this->assertStringContainsString('asha@example.com', implode(',', (array) $archive['recipients']));
        $this->assertStringContainsString('We received your message', (string) $archive['subject']);
    }

    public function testContactFormRejectsInvalidInputAndHeaderInjection(): void
    {
        $this->configureMail();

        $this->post('/contact', $this->contactPost([
            'name'    => "Mallory\r\nBcc: victim@example.com",
            'email'   => 'not-an-email',
            'message' => 'short',
        ]))->assertRedirectTo(url_to('web.contact'));

        $errors = session('_ci_validation_errors');
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('message', $errors);
        $this->assertEmpty(service('email')->archive);
        $this->assertSame([], model(ContactMessageModel::class)->findAll());
    }

    public function testContactHoneypotSilentlyDropsBotSubmissions(): void
    {
        $this->configureMail();

        $this->post('/contact', $this->contactPost(['website' => 'http://spam.example']))
            ->assertSessionHas('success');

        $this->assertEmpty(service('email')->archive);
        $this->assertSame([], model(ContactMessageModel::class)->findAll());
    }

    public function testNavigationLinksToPublicPages(): void
    {
        $page = $this->get('/about');

        $page->assertOK();
        $page->assertSee(url_to('web.courses'));
        $page->assertSee(url_to('web.contact'));
        $page->assertSee(url_to('web.login'));
        $productUrl = service('vendorSupport')->vendor()['productUrl'];
        $page->assertSee('Build with');
        $page->assertSee($productUrl);
        $page->assertSee('>' . config(\Config\MGV::class)->appName . '</a>');
        $page->assertDontSee('/open-source/mgv-learn');
        $page->assertDontSee('Powered by');
    }

    public function testPublicFooterCreditUsesTheProductNameNotTheSiteTitle(): void
    {
        model(SettingModel::class)->setValue('site_name', 'Academy of Demo');

        $page = $this->get('/');
        $page->assertOK();
        $html = (string) $page->getBody();

        $productUrl = service('vendorSupport')->vendor()['productUrl'];
        $this->assertMatchesRegularExpression(
            '/class="mgv-public-footer__credit">[\s\S]*Build with <a href="' . preg_quote($productUrl, '/') . '"[^>]*>' . preg_quote(config(\Config\MGV::class)->appName, '/') . '<\/a>/',
            $html
        );
        $this->assertSame(1, preg_match('/class="mgv-public-footer__credit">[\s\S]*?<\/div>/', $html, $credit));
        $this->assertStringNotContainsString('Academy of Demo', $credit[0]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function publishedCourse(array $overrides = []): array
    {
        return $this->createCourse($this->admin, array_merge([
            'status'       => CourseModel::STATUS_PUBLISHED,
            'published_at' => gmdate('Y-m-d H:i:s'),
        ], $overrides));
    }

    /**
     * @param array<string, mixed> $section
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function pdfLesson(array $section, array $overrides = []): array
    {
        return $this->createLesson($section, array_merge([
            'lesson_type' => LessonModel::TYPE_PDF,
            'attachment'  => service('uploadStorage')->storePdfContents((string) file_get_contents($this->makePdf())),
        ], $overrides));
    }

    private function configureMail(): void
    {
        $config            = config(Email::class);
        $config->fromEmail = 'noreply@example.com';
        $config->fromName  = 'MGV Learn';
        $config->protocol  = 'smtp';
        $config->SMTPHost  = 'smtp.example.com';

        service('siteSettings')->save(['support_email' => 'help@example.com']);
        Config\Services::injectMock('email', new MockEmail($config));
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function contactPost(array $overrides = []): array
    {
        return array_merge([
            'name'    => 'Asha Rao',
            'email'   => 'asha@example.com',
            'subject' => 'Question',
            'message' => 'I would like to buy this course.',
            'website' => '',
        ], $overrides);
    }

    /**
     * @param list<string> $needles
     */
    private function assertOrder(string $haystack, array $needles): void
    {
        $positions = array_map(static fn (string $needle): int|false => strpos($haystack, $needle), $needles);

        $this->assertNotContains(false, $positions, 'Every course should be listed.');
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'Courses are not in the expected order: ' . implode(', ', $needles));
    }
}
