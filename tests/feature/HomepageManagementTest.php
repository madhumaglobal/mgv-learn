<?php

use App\Models\CourseModel;
use Tests\Support\CourseFixtures;
use Tests\Support\FeatureTestCase;

/**
 * Admin → Homepage management: editing every section's text, buttons, and
 * visibility toggles and verifying they render safely on the public homepage.
 *
 * @internal
 */
final class HomepageManagementTest extends FeatureTestCase
{
    use CourseFixtures;

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdmin();
        $this->withSession([]);
    }

    public function testAdminCanEditAllHomepageTextAndSections(): void
    {
        $this->createCourse($this->admin, ['title' => 'AI Mastery', 'status' => CourseModel::STATUS_PUBLISHED, 'is_featured' => 1]);
        $this->createCourse($this->admin, ['title' => 'Prompt Craft', 'status' => CourseModel::STATUS_PUBLISHED]);

        $form = $this->actingAs($this->admin)->get('/admin/homepage');
        $form->assertOK();
        $form->assertSee('Hero section');
        $form->assertSee('Bottom call-to-action banner');

        $this->actingAs($this->admin)->post('/admin/homepage', [
            'home_hero_eyebrow'        => 'Curated <AI> Hub',
            'hero_title'               => 'Master Modern Tech',
            'hero_subtitle'            => 'Hand-picked partner courses for builders.',
            'home_hero_cta_label'      => 'See all programs',
            'home_hero_cta_url'        => '/courses',
            'home_hero_trust_1'        => 'Vetted instructors',
            'home_hero_trust_2'        => 'Direct partner checkout',
            'home_hero_trust_3'        => '',
            'home_hero_showcase_label' => 'Top pick',

            'home_show_stats'          => '1',
            'home_stat_3_text'         => 'Verified links',
            'home_stat_4_text'         => 'Updated weekly',

            'home_show_featured'       => '1',
            'home_featured_eyebrow'    => 'Editor picks',
            'home_featured_title'      => 'Best Programs',
            'home_featured_subtitle'   => 'Our highest-rated courses.',
            'home_featured_button'     => 'Browse catalog',

            'home_show_recent'         => '1',
            'home_recent_eyebrow'      => 'Fresh',
            'home_recent_title'        => 'Latest Additions',
            'home_recent_subtitle'     => 'Newly curated courses.',
            'home_recent_button'       => 'All new',

            'home_show_why'            => '1',
            'home_why_eyebrow'         => 'Why us',
            'home_why_title'           => 'Curated for outcomes',
            'home_why_subtitle'        => 'Only courses worth your time.',
            'home_why_1_title'         => 'No fluff',
            'home_why_1_text'          => 'Practical projects only.',
            'home_why_2_title'         => 'Trusted partners',
            'home_why_2_text'          => 'Buy directly from creators.',
            'home_why_3_title'         => '',
            'home_why_3_text'          => '',
            'home_why_4_title'         => '',
            'home_why_4_text'          => '',

            'home_show_how'            => '1',
            'home_how_eyebrow'         => 'Simple',
            'home_how_title'           => 'Three quick steps',
            'home_how_1_title'         => 'Pick a track',
            'home_how_1_text'          => 'Compare hand-picked courses.',
            'home_how_2_title'         => 'Click through',
            'home_how_2_text'          => 'Purchase securely on the partner site.',
            'home_how_3_title'         => 'Start building',
            'home_how_3_text'          => 'Apply skills immediately.',

            'home_show_cta'            => '1',
            'home_cta_title'           => 'Need a recommendation?',
            'home_cta_text'            => 'Reach out and we will help you choose.',
            'home_cta_button_label'    => 'Contact us',
            'home_cta_button_url'      => '/contact',
            'home_cta_secondary_label' => 'Join community',
            'home_cta_secondary_url'   => 'https://community.example.com',
        ])->assertSessionHas('success', 'Homepage content saved.');

        $this->withSession([]);
        $home = $this->get('/');
        $home->assertOK();
        $home->assertSee('Curated &lt;AI&gt; Hub');
        $home->assertSee('Master Modern Tech');
        $home->assertSee('Hand-picked partner courses for builders.');

        $longIntro = trim(str_repeat('Learn practical skills at your own pace, with clear lessons and real examples. ', 8));
        $this->actingAs($this->admin)->post('/admin/homepage', [
            'hero_subtitle' => $longIntro,
        ])->assertSessionHas('success', 'Homepage content saved.');

        $this->withSession([]);
        $introPage = $this->get('/');
        $introPage->assertOK();
        $introPage->assertSee($longIntro);
        $home->assertSee('See all programs');
        $home->assertSee('Vetted instructors');
        $home->assertSee('Direct partner checkout');
        $home->assertSee('Top pick');
        $home->assertSee('Verified links');
        $home->assertSee('Updated weekly');
        $home->assertSee('Best Programs');
        $home->assertSee('Latest Additions');
        $home->assertSee('Prompt Craft');
        $home->assertSee('Curated for outcomes');
        $home->assertSee('No fluff');
        $home->assertSee('Three quick steps');
        $home->assertSee('Pick a track');
        $home->assertSee('Need a recommendation?');
        $home->assertSee('Join community');
        $home->assertSee('https://community.example.com');
    }

    public function testAdminCanAddUpToEightHeroHighlights(): void
    {
        $payload = [];
        for ($i = 1; $i <= \App\Services\SettingsService::HERO_TRUST_MAX; $i++) {
            $payload['home_hero_trust_' . $i]           = 'Highlight ' . $i;
            $payload['home_hero_trust_' . $i . '_value'] = ($i * 10) . '%';
        }

        $this->actingAs($this->admin)->post('/admin/homepage', $payload)
            ->assertSessionHas('success', 'Homepage content saved.');

        $this->withSession([]);
        $home = $this->get('/');
        $longLabel = trim(str_repeat('Practical lesson preview for working professionals. ', 6));

        $this->actingAs($this->admin)->post('/admin/homepage', [
            'home_hero_trust_1'       => $longLabel,
            'home_hero_trust_1_value' => '100%',
        ])->assertSessionHas('success', 'Homepage content saved.');

        $this->withSession([]);
        $longHome = $this->get('/');
        $longHome->assertOK();
        $longHome->assertSee($longLabel);

        $home->assertOK();
        $html = (string) $home->getBody();
        $this->assertSame(8, substr_count($html, 'pankh-trust-stat"'));
        for ($i = 1; $i <= 8; $i++) {
            $home->assertSee('Highlight ' . $i);
            $this->assertStringContainsString('data-count="' . ($i * 10) . '"', $html);
        }

        $form = $this->actingAs($this->admin)->get('/admin/homepage');
        $form->assertOK();
        $form->assertSee('Add highlight');
        $form->assertSee('Highlight 8');

        $cleared = [
            'home_hero_trust_1'       => 'Kept one',
            'home_hero_trust_1_value' => '12+',
            'home_hero_trust_2'       => 'Kept two',
            'home_hero_trust_2_value' => '5k',
        ];
        for ($i = 3; $i <= \App\Services\SettingsService::HERO_TRUST_MAX; $i++) {
            $cleared['home_hero_trust_' . $i]           = '';
            $cleared['home_hero_trust_' . $i . '_value'] = '';
        }

        $this->actingAs($this->admin)->post('/admin/homepage', $cleared)
            ->assertSessionHas('success', 'Homepage content saved.');

        $this->withSession([]);
        $after = $this->get('/');
        $after->assertOK();
        $after->assertSee('Kept one');
        $after->assertSee('Kept two');
        $after->assertDontSee('Highlight 3');
        $after->assertDontSee('Highlight 8');
        $this->assertSame(2, substr_count((string) $after->getBody(), 'pankh-trust-stat"'));
    }

    public function testAdminCanHideTheHeroCourseCard(): void
    {
        $this->createCourse($this->admin, ['title' => 'Hero Showcase Course', 'status' => CourseModel::STATUS_PUBLISHED, 'is_featured' => 1]);

        $this->withSession([]);
        $shown = $this->get('/');
        $shown->assertOK();
        $shown->assertSeeElement('.pankh-hero__showcase');
        $this->assertStringNotContainsString('pankh-hero--full', (string) $shown->getBody());
        $shown->assertSee('Hero Showcase Course');

        $form = $this->actingAs($this->admin)->get('/admin/homepage');
        $form->assertOK();
        $form->assertSee('Show course card');

        $this->actingAs($this->admin)->post('/admin/homepage', [
            'home_hero_show_course' => '0',
        ])->assertSessionHas('success', 'Homepage content saved.');

        $this->withSession([]);
        $hidden = $this->get('/');
        $hidden->assertOK();
        $html = (string) $hidden->getBody();
        $this->assertStringContainsString('pankh-hero pankh-hero--full', $html);
        $this->assertStringNotContainsString('pankh-hero__showcase', $html);
        $this->assertStringNotContainsString('pankh-hero__panel', $html);
        $this->assertStringContainsString('class="col-12"', $html);
        $hidden->assertSee('Hero Showcase Course');
    }

    public function testAdminCanHideHomepageSections(): void
    {
        $this->createCourse($this->admin, ['title' => 'Hidden Featured Course', 'status' => CourseModel::STATUS_PUBLISHED, 'is_featured' => 1]);

        $this->actingAs($this->admin)->post('/admin/homepage', [
            'home_show_stats'    => '0',
            'home_show_featured' => '0',
            'home_show_recent'   => '0',
            'home_show_why'      => '0',
            'home_show_how'      => '0',
            'home_show_cta'      => '0',
        ])->assertSessionHas('success', 'Homepage content saved.');

        $this->withSession([]);
        $home = $this->get('/');
        $home->assertOK();
        $home->assertDontSee('Catalog at a glance');
        $home->assertDontSee('Featured courses');
        $home->assertDontSee('Recently published');
        $home->assertDontSee('Why learn here');
        $home->assertDontSee('How it works');
        $home->assertDontSee('Ready to start learning?');
    }

    public function testInvalidHomepageButtonUrlsAreRejected(): void
    {
        $this->actingAs($this->admin)->post('/admin/homepage', [
            'home_hero_cta_url'      => 'javascript:alert(1)',
            'home_cta_button_url'    => 'data:text/html,boom',
            'home_cta_secondary_url' => 'not a valid url',
        ])->assertRedirectTo(url_to('admin.homepage'));

        $errors = session('_ci_validation_errors');
        $this->assertArrayHasKey('home_hero_cta_url', $errors);
        $this->assertArrayHasKey('home_cta_button_url', $errors);
        $this->assertArrayHasKey('home_cta_secondary_url', $errors);
    }

    public function testHomepageEditActionLivesUnderPagesAndNotInSidebar(): void
    {
        $pages = $this->actingAs($this->admin)->get('/admin/pages');
        $pages->assertOK();
        $pages->assertSee('Edit homepage');
        $pages->assertSee(url_to('admin.homepage'));
        $pages->assertSee('Edit about');
        $pages->assertSee(url_to('admin.pages.about'));
        $pages->assertSee('Edit contact');
        $pages->assertSee(url_to('admin.pages.contact'));

        // Sidebar should not have a standalone Homepage nav link
        $this->assertStringNotContainsString('<span>Homepage</span>', $pages->getBody());
    }

    public function testAdminCanEditAboutPageContentAndHideSidebar(): void
    {
        $form = $this->actingAs($this->admin)->get('/admin/pages/about');
        $form->assertOK();
        $form->assertSee('About page');

        $this->actingAs($this->admin)->post('/admin/pages/about', [
            'about_hero_eyebrow'        => 'Who we are',
            'about_hero_title'          => 'Our Story',
            'about_hero_subtitle'       => 'Built for independent educators.',
            'about_story_title'         => 'How it started',
            'about_content'             => "We curate practical courses.\n\nLearn directly from experts.",
            'about_primary_cta_label'   => 'Explore catalog',
            'about_primary_cta_url'     => '/courses',
            'about_secondary_cta_label' => 'Talk to us',
            'about_secondary_cta_url'   => '/contact',
            'about_show_sidebar'        => '1',
            'about_sidebar_title'       => 'What makes us different',
            'about_highlight_1_title'   => 'Hand-picked',
            'about_highlight_1_text'    => 'Every course is vetted.',
            'about_highlight_2_title'   => '',
            'about_highlight_2_text'    => '',
            'about_highlight_3_title'   => '',
            'about_highlight_3_text'    => '',
            'about_show_stats'          => '0',
            'about_show_mission'        => '1',
            'about_mission_title'       => 'Why we exist',
            'about_mission_card_title'  => 'Mission statement',
            'about_mission_card_text'   => 'Make practical skills accessible.',
            'about_vision_card_title'   => 'Vision statement',
            'about_vision_card_text'    => 'Empower learners worldwide.',
            'about_show_values'         => '1',
            'about_values_title'        => 'Our standards',
            'about_value_1_title'       => 'Quality first',
            'about_value_1_text'        => 'Zero fluff in any lesson.',
            'about_show_cta'            => '1',
            'about_cta_title'           => 'Start your journey',
            'about_cta_text'            => 'Pick a course today.',
        ])->assertSessionHas('success', 'About page saved.');

        $this->withSession([]);
        $about = $this->get('/about');
        $about->assertOK();
        $about->assertSee('Who we are');
        $about->assertSee('Our Story');
        $about->assertSee('How it started');
        $about->assertSee('Built for independent educators.');
        $about->assertSee('We curate practical courses.');
        $about->assertSee('Explore catalog');
        $about->assertSee('Talk to us');
        $about->assertSee('What makes us different');
        $about->assertSee('Hand-picked');
        $about->assertSee('Why we exist');
        $about->assertSee('Mission statement');
        $about->assertSee('Vision statement');
        $about->assertSee('Our standards');
        $about->assertSee('Quality first');
        $about->assertSee('Start your journey');

        // Hide optional sections
        $this->actingAs($this->admin)->post('/admin/pages/about', [
            'about_show_sidebar' => '0',
            'about_show_mission' => '0',
            'about_show_values'  => '0',
            'about_show_cta'     => '0',
        ])->assertSessionHas('success', 'About page saved.');

        $this->withSession([]);
        $aboutHidden = $this->get('/about');
        $aboutHidden->assertOK();
        $aboutHidden->assertDontSee('What makes us different');
        $aboutHidden->assertDontSee('Why we exist');
        $aboutHidden->assertDontSee('Our standards');
        $aboutHidden->assertDontSee('Start your journey');
    }

    public function testAdminCanEditContactPageContentAndHideSidebar(): void
    {
        $form = $this->actingAs($this->admin)->get('/admin/pages/contact');
        $form->assertOK();
        $form->assertSee('Contact page');

        $this->actingAs($this->admin)->post('/admin/pages/contact', [
            'contact_hero_title'    => 'Get in touch',
            'contact_hero_subtitle' => 'We reply within one business day.',
            'contact_submit_label'  => 'Submit enquiry',
            'contact_show_sidebar'  => '1',
            'contact_sidebar_title' => 'Quick notes',
            'contact_tip_1'         => 'Include the course name in your message.',
            'contact_tip_2'         => '',
            'contact_tip_3'         => '',
            'contact_email_prefix'  => 'Email us at',
            'support_email'         => 'hello@example.com',
            'contact_phone_label'   => 'Call:',
            'contact_phone'         => '+91 98765 43210',
        ])->assertSessionHas('success', 'Contact page saved.');

        $this->withSession([]);
        $contact = $this->get('/contact');
        $contact->assertOK();
        $contact->assertSee('Get in touch');
        $contact->assertSee('We reply within one business day.');
        $contact->assertSee('Submit enquiry');
        $contact->assertSee('Quick notes');
        $contact->assertSee('Include the course name in your message.');
        $contact->assertSee('Email us at');
        $contact->assertSee('hello@example.com');
        $contact->assertSee('Call:');
        $contact->assertSee('+91 98765 43210');

        // Hide sidebar
        $this->actingAs($this->admin)->post('/admin/pages/contact', [
            'contact_show_sidebar' => '0',
        ])->assertSessionHas('success', 'Contact page saved.');

        $this->withSession([]);
        $contactHidden = $this->get('/contact');
        $contactHidden->assertOK();
        $contactHidden->assertDontSee('Quick notes');
    }
}
