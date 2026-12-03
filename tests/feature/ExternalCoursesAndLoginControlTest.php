<?php

use App\Models\CourseModel;
use App\Services\SettingsService;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * Controls for disabling student login and selling courses via external payment
 * or affiliate links instead of the built-in payment gateway.
 *
 * @internal
 */
final class ExternalCoursesAndLoginControlTest extends FeatureTestCase
{
    use CourseFixtures;

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
        $this->withSession([]);
    }

    public function testAdminCanConfigureExternalLinkModeAndDisableStudentLogin(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'             => 'Affiliate Academy',
            'default_currency'      => 'USD',
            'brand_color'           => '#1d4ed8',
            'checkout_mode'         => SettingsService::CHECKOUT_MODE_EXTERNAL,
            'student_login_enabled' => '0',
            'registration_enabled'  => '1',
        ])->assertSessionHas('success', 'Settings saved.');

        $settings = service('siteSettings');

        $this->assertSame(SettingsService::CHECKOUT_MODE_EXTERNAL, $settings->checkoutMode());
        $this->assertTrue($settings->externalLinksEnabled());
        $this->assertFalse($settings->gatewayCheckoutEnabled());
        $this->assertFalse($settings->studentLoginEnabled());
        $this->assertFalse($settings->registrationEnabled());
    }

    public function testDisablingStudentLoginHidesAuthUiAndBlocksStudentAuthWhileKeepingAdminLoginOpen(): void
    {
        $student = $this->createUser(['email' => 'learner@example.com', 'password' => 'StrongPass1!']);
        $admin   = $this->createUser(['email' => 'boss@example.com', 'password' => 'AdminPass123!', 'role' => 'admin']);
        service('siteSettings')->save(['student_login_enabled' => '0']);

        // Public homepage hides Sign in / Create account links from navbar, hero, and footer
        $this->withSession([]);
        $home = $this->get('/');
        $home->assertOK();
        $home->assertDontSee(url_to('web.login'));
        $home->assertDontSee(url_to('web.register'));

        // Student auth routes redirect to homepage
        $this->get('/login')->assertRedirectTo(url_to('web.home'));
        $this->post('/login', [
            'email'    => $student['email'],
            'password' => 'StrongPass1!',
        ])->assertRedirectTo(url_to('web.home'));
        $this->assertNull(service('auth')->user());

        $this->get('/register')->assertRedirectTo(url_to('web.home'));
        $this->get('/forgot-password')->assertRedirectTo(url_to('web.home'));

        // Admin login remains accessible and works
        $adminLogin = $this->get('/admin/login');
        $adminLogin->assertOK();

        $this->post('/admin/login', [
            'email'    => $admin['email'],
            'password' => 'AdminPass123!',
        ])->assertRedirectTo(url_to('admin.dashboard'));
    }

    public function testExternalAffiliateCourseCanBeCreatedValidatedAndPublishedWithoutLessons(): void
    {
        service('siteSettings')->save([
            'checkout_mode'         => SettingsService::CHECKOUT_MODE_EXTERNAL,
            'student_login_enabled' => '0',
        ]);

        // Reject unsafe URL scheme
        $this->actingAs($this->admin)->post('/admin/courses', [
            'title'        => 'Unsafe Link Course',
            'access_type'  => CourseModel::ACCESS_EXTERNAL,
            'external_url' => 'javascript:alert(1)',
        ])->assertRedirectTo(url_to('admin.courses.new'));

        $this->assertArrayHasKey('external_url', session('_ci_validation_errors'));

        // Create a valid external / affiliate course with price, sale price, and custom button label
        $response = $this->actingAs($this->admin)->post('/admin/courses', [
            'title'                => 'Partner AI Bootcamp',
            'short_description'    => 'Learn applied AI on our partner platform.',
            'description'          => 'Full details about this affiliate course.',
            'access_type'          => CourseModel::ACCESS_EXTERNAL,
            'external_url'         => 'https://partner.example.com/courses/ai-bootcamp?ref=pankh',
            'external_button_text' => 'Enroll on Partner Site',
            'external_new_tab'     => '1',
            'price'                => '99.00',
            'sale_price'           => '49.00',
            'is_featured'          => '1',
        ]);

        $course = model(CourseModel::class)->findBySlug('partner-ai-bootcamp');
        $this->assertNotNull($course);
        $response->assertRedirectTo(url_to('admin.courses.edit', (int) $course['id']));

        // Publish directly with 0 lessons
        $this->actingAs($this->admin)->post('/admin/courses/' . $course['id'] . '/status', [
            'status' => CourseModel::STATUS_PUBLISHED,
        ])->assertSessionHas('success', 'Course published.');

        // Guest can view the course and click the external link directly without logging in
        $this->withSession([]);
        $page = $this->get('/courses/partner-ai-bootcamp');
        $page->assertOK();
        $page->assertSee('Partner AI Bootcamp');
        $page->assertSee('Enroll on Partner Site');
        $page->assertSee('https://partner.example.com/courses/ai-bootcamp?ref=pankh');
        $page->assertSee('target="_blank"');
        $page->assertSee('$49.00');
        $page->assertSee('$99.00');
        $page->assertDontSee('Curriculum'); // No empty curriculum card when 0 lessons

        // Built-in checkout route redirects back to the course page
        $this->get('/checkout/partner-ai-bootcamp')
            ->assertRedirectTo(url_to('web.courses.show', 'partner-ai-bootcamp') . '#enroll');
    }

    public function testUnpricedExternalAffiliateCourseWorksInCatalogAndOnCoursePage(): void
    {
        service('siteSettings')->save([
            'checkout_mode'         => SettingsService::CHECKOUT_MODE_BOTH,
            'student_login_enabled' => '0',
        ]);

        $courseId = service('courseManager')->create([
            'title'            => 'Curated Cloud Track',
            'access_type'      => CourseModel::ACCESS_EXTERNAL,
            'external_url'     => 'https://example.org/cloud-track',
            'external_new_tab' => '0',
            'price'            => '',
        ], (int) $this->admin['id']);

        $course = model(CourseModel::class)->find($courseId);
        service('courseManager')->changeStatus($course, CourseModel::STATUS_PUBLISHED);

        $this->withSession([]);
        $catalog = $this->get('/courses');
        $catalog->assertOK();
        $catalog->assertSee('Curated Cloud Track');
        $catalog->assertSee('External course');
        $catalog->assertSee('View details');

        $page = $this->get('/courses/curated-cloud-track');
        $page->assertOK();
        $page->assertSee('Go to course');
        $page->assertSee('https://example.org/cloud-track');
        $this->assertStringNotContainsString(
            'data-testid="external-course-link"' . "\n" . '               target="_blank"',
            $page->getBody()
        );
        $this->assertMatchesRegularExpression(
            '/href="https:\/\/example\.org\/cloud-track"[^>]*data-testid="external-course-link"\s+rel="noopener noreferrer sponsored"/',
            $page->getBody()
        );
    }

    public function testCheckoutModeGatewayDisablesExternalOptionInCourseFormAndBothShowsAllThree(): void
    {
        // Default gateway mode
        $gatewayForm = $this->actingAs($this->admin)->get('/admin/courses/new');
        $gatewayForm->assertOK();
        $gatewayForm->assertSee('id="access-paid"');
        $gatewayForm->assertDontSee('id="access-external"');

        // External link only mode
        service('siteSettings')->save(['checkout_mode' => SettingsService::CHECKOUT_MODE_EXTERNAL]);
        $externalForm = $this->actingAs($this->admin)->get('/admin/courses/new');
        $externalForm->assertOK();
        $externalForm->assertSee('id="access-external"');
        $externalForm->assertDontSee('id="access-paid"');

        // Both mode
        service('siteSettings')->save(['checkout_mode' => SettingsService::CHECKOUT_MODE_BOTH]);
        $bothForm = $this->actingAs($this->admin)->get('/admin/courses/new');
        $bothForm->assertOK();
        $bothForm->assertSee('id="access-free"');
        $bothForm->assertSee('id="access-paid"');
        $bothForm->assertSee('id="access-external"');
    }

    public function testHeaderCtaButtonShowsOnRightSideInExternalModeAndValidatesInput(): void
    {
        // Reject missing label and unsafe URL when enabled in external mode
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'             => 'Affiliate Academy',
            'default_currency'      => 'USD',
            'brand_color'           => '#1d4ed8',
            'checkout_mode'         => SettingsService::CHECKOUT_MODE_EXTERNAL,
            'header_cta_enabled'    => '1',
            'header_cta_label'      => '',
            'header_cta_url'        => 'javascript:alert(1)',
            'student_login_enabled' => '0',
            'registration_enabled'  => '0',
        ])->assertRedirectTo(url_to('admin.settings'));

        $errors = session('_ci_validation_errors');
        $this->assertArrayHasKey('header_cta_label', $errors);
        $this->assertArrayHasKey('header_cta_url', $errors);

        // Save valid CTA button in external link mode
        $this->actingAs($this->admin)->post('/admin/settings', [
            'site_name'             => 'Affiliate Academy',
            'default_currency'      => 'USD',
            'brand_color'           => '#1d4ed8',
            'checkout_mode'         => SettingsService::CHECKOUT_MODE_EXTERNAL,
            'header_cta_enabled'    => '1',
            'header_cta_label'      => 'Book a free call',
            'header_cta_url'        => 'https://cal.example.com/intro',
            'header_cta_new_tab'    => '1',
            'student_login_enabled' => '0',
            'registration_enabled'  => '0',
        ])->assertSessionHas('success', 'Settings saved.');

        // Guest sees CTA button on the right side of the navbar (no Sign in / Create account)
        $this->withSession([]);
        $home = $this->get('/');
        $home->assertOK();
        $home->assertSee('data-testid="header-cta"');
        $home->assertSee('Book a free call');
        $home->assertSee('https://cal.example.com/intro');
        $home->assertDontSee(url_to('web.login'));

        // Switching back to gateway-only mode hides the external-mode header CTA
        service('siteSettings')->save(['checkout_mode' => SettingsService::CHECKOUT_MODE_GATEWAY]);
        $homeGateway = $this->get('/');
        $homeGateway->assertOK();
        $homeGateway->assertDontSee('data-testid="header-cta"');
    }

    public function testAdminCanReorderCoursesAndPublicCatalogFollowsOrder(): void
    {
        $firstId = service('courseManager')->create([
            'title'        => 'First Course',
            'access_type'  => CourseModel::ACCESS_EXTERNAL,
            'external_url' => 'https://example.com/1',
            'is_featured'  => '1',
        ], (int) $this->admin['id']);

        $secondId = service('courseManager')->create([
            'title'        => 'Second Course',
            'access_type'  => CourseModel::ACCESS_EXTERNAL,
            'external_url' => 'https://example.com/2',
            'is_featured'  => '1',
        ], (int) $this->admin['id']);

        $thirdId = service('courseManager')->create([
            'title'        => 'Third Course',
            'access_type'  => CourseModel::ACCESS_EXTERNAL,
            'external_url' => 'https://example.com/3',
            'is_featured'  => '1',
        ], (int) $this->admin['id']);

        $courses = model(CourseModel::class);
        foreach ([$firstId, $secondId, $thirdId] as $id) {
            service('courseManager')->changeStatus($courses->find($id), CourseModel::STATUS_PUBLISHED);
        }

        // Move Third Course up twice so it becomes #1
        $move1 = $this->actingAs($this->admin)->post('/admin/courses/' . $thirdId . '/move', ['direction' => 'up']);
        $move1->assertRedirectTo(url_to('admin.courses'));
        $move1->assertSessionHas('success', 'Course order updated.');

        $move2 = $this->actingAs($this->admin)->post('/admin/courses/' . $thirdId . '/move', ['direction' => 'up']);
        $move2->assertRedirectTo(url_to('admin.courses'));
        $move2->assertSessionHas('success', 'Course order updated.');

        // Admin courses list reflects new order: Third, First, Second
        $adminList = (string) $this->actingAs($this->admin)->get('/admin/courses')->response()->getBody();
        $this->assertLessThan(strpos($adminList, 'First Course'), strpos($adminList, 'Third Course'));
        $this->assertLessThan(strpos($adminList, 'Second Course'), strpos($adminList, 'First Course'));

        // Public catalog default order matches: Third, First, Second
        $this->withSession([]);
        $catalog = (string) $this->get('/courses')->response()->getBody();
        $this->assertLessThan(strpos($catalog, 'First Course'), strpos($catalog, 'Third Course'));
        $this->assertLessThan(strpos($catalog, 'Second Course'), strpos($catalog, 'First Course'));
    }
}
