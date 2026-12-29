<?php

use CodeIgniter\Router\RouteCollection;

/**
 * MGV Learn Route Definitions
 *
 * Routing Conventions:
 * - Auto-routing is disabled (`Config\Routing::$autoRoute = false`).
 * - Every route is explicitly declared and named using `<area>.<resource>.<action>`.
 * - Controllers are grouped by area namespace:
 *     - Public Website : App\Controllers\Web     (prefix: `/`,        names: `web.*`)
 *     - Authentication : App\Controllers\Auth    (guest-only pages,   names: `web.login`, `admin.login`, ...)
 *     - Student Portal : App\Controllers\Student (prefix: `/student`, names: `student.*`, filters: auth + role:student)
 *     - Admin Panel    : App\Controllers\Admin   (prefix: `/admin`,   names: `admin.*`,   filters: auth:admin + role:admin)
 * - State-changing actions (login, logout, register, updates) are POST-only and CSRF-protected globally.
 *
 * @var RouteCollection $routes
 */

// --------------------------------------------------------------------
// Public Website
// --------------------------------------------------------------------
$routes->group('', ['namespace' => 'App\Controllers\Web'], static function (RouteCollection $routes): void {
    $routes->get('/', 'HomeController::index', ['as' => 'web.home']);
    $routes->get('about', 'PageController::about', ['as' => 'web.about']);
    $routes->get('blog', 'BlogController::index', ['as' => 'web.blog']);
    $routes->get('blog/(:segment)', 'BlogController::show/$1', ['as' => 'web.blog.show']);
    $routes->get('testimonials', 'TestimonialController::index', ['as' => 'web.testimonials']);
    $routes->get('testimonials/feed', 'TestimonialController::feed', ['as' => 'web.testimonials.feed']);
    $routes->get('testimonials/home-feed', 'TestimonialController::homeFeed', ['as' => 'web.testimonials.home_feed']);
    $routes->get('contact', 'PageController::contact', ['as' => 'web.contact']);
    $routes->post('contact', 'PageController::sendContact', ['as' => 'web.contact.send']);

    // Admin-managed pages (Admin → Pages), e.g. /p/privacy-policy.
    $routes->get('p/(:segment)', 'PageController::show/$1', ['as' => 'web.page']);

    // Catalog: published courses only. Lesson pages and files check access themselves
    // (free previews are public; everything else needs an active enrollment).
    $routes->get('courses', 'CourseController::index', ['as' => 'web.courses']);
    $routes->get('courses/(:segment)', 'CourseController::show/$1', ['as' => 'web.courses.show']);
    $routes->get('courses/(:segment)/lessons/(:num)', 'CourseController::lesson/$1/$2', ['as' => 'web.courses.lesson']);
    $routes->get('courses/(:segment)/lessons/(:num)/file', 'CourseController::file/$1/$2', ['as' => 'web.lessons.file']);

    // Uploaded media is stored outside public/ and streamed after access checks.
    $routes->get('media/course-thumbnails/(:segment)', 'MediaController::courseThumbnail/$1', ['as' => 'media.course.thumbnail']);
    $routes->get('media/site/(:segment)', 'MediaController::siteAsset/$1', ['as' => 'media.site.asset']);
    $routes->get('media/testimonials/(:segment)', 'MediaController::testimonialVideo/$1', ['as' => 'media.testimonial.video']);
    $routes->get('media/avatars/(:segment)', 'MediaController::avatar/$1', ['as' => 'media.avatar']);
    $routes->get('media/blog/(:segment)', 'MediaController::blogImage/$1', ['as' => 'media.blog.image']);
    $routes->get('media/content/(:segment)', 'MediaController::contentImage/$1', ['as' => 'media.content.image']);
});

// --------------------------------------------------------------------
// Authentication (guest-only)
// --------------------------------------------------------------------
$routes->group('', ['namespace' => 'App\Controllers\Auth', 'filter' => 'guest'], static function (RouteCollection $routes): void {
    $routes->get('login', 'LoginController::studentForm', ['as' => 'web.login']);
    $routes->post('login', 'LoginController::studentAttempt', ['as' => 'web.login.attempt']);

    $routes->get('register', 'RegisterController::form', ['as' => 'web.register']);
    $routes->post('register', 'RegisterController::store', ['as' => 'web.register.store']);

    $routes->get('forgot-password', 'PasswordResetController::requestForm', ['as' => 'web.password.forgot']);
    $routes->post('forgot-password', 'PasswordResetController::sendLink', ['as' => 'web.password.email']);
    $routes->get('reset-password/(:segment)', 'PasswordResetController::resetForm/$1', ['as' => 'web.password.reset']);
    $routes->post('reset-password/(:segment)', 'PasswordResetController::update/$1', ['as' => 'web.password.update']);

    $routes->get('admin/login', 'LoginController::adminForm', ['as' => 'admin.login']);
    $routes->post('admin/login', 'LoginController::adminAttempt', ['as' => 'admin.login.attempt']);
});

$routes->post('logout', 'Auth\LogoutController::index', ['as' => 'web.logout', 'filter' => 'auth']);

// --------------------------------------------------------------------
// Student Portal
// --------------------------------------------------------------------
$routes->group('student', ['namespace' => 'App\Controllers\Student', 'filter' => ['auth', 'role:student']], static function (RouteCollection $routes): void {
    $routes->get('/', 'DashboardController::index', ['as' => 'student.dashboard']);
    $routes->get('courses', 'CourseController::index', ['as' => 'student.courses']);

    // Enrollment. The GET route is where guests return after signing in; it never changes data.
    $routes->get('courses/(:segment)/enroll', 'EnrollmentController::start/$1', ['as' => 'student.enroll.start']);
    $routes->post('courses/(:segment)/enroll', 'EnrollmentController::enroll/$1', ['as' => 'student.enroll']);

    // Learning
    $routes->get('learn/(:segment)', 'LearnController::course/$1', ['as' => 'student.learn']);
    $routes->get('learn/(:segment)/lessons/(:num)', 'LearnController::lesson/$1/$2', ['as' => 'student.learn.lesson']);
    $routes->post('learn/(:segment)/lessons/(:num)/complete', 'LearnController::complete/$1/$2', ['as' => 'student.learn.complete']);
    $routes->post('learn/(:segment)/lessons/(:num)/incomplete', 'LearnController::incomplete/$1/$2', ['as' => 'student.learn.incomplete']);

    $routes->get('profile', 'ProfileController::index', ['as' => 'student.profile']);
    $routes->post('profile', 'ProfileController::update', ['as' => 'student.profile.update']);
    $routes->post('profile/password', 'ProfileController::updatePassword', ['as' => 'student.profile.password']);
});

// --------------------------------------------------------------------
// Checkout & Payments (students; App\Controllers)
// Amounts come from the database. Access is granted only after the server
// verifies the payment signature and the gateway reports it as captured.
// --------------------------------------------------------------------
$routes->group('checkout', ['namespace' => 'App\Controllers'], static function (RouteCollection $routes): void {
    $routes->get('(:segment)', 'CheckoutController::guestShow/$1', ['as' => 'web.checkout']);
    $routes->post('(:segment)', 'CheckoutController::guestStart/$1', ['as' => 'web.checkout.start']);
    $routes->post('(:segment)/login', 'CheckoutController::guestLogin/$1', ['as' => 'web.checkout.login']);
});

$routes->group('student', ['namespace' => 'App\Controllers', 'filter' => ['auth', 'role:student']], static function (RouteCollection $routes): void {
    $routes->get('checkout/(:segment)', 'CheckoutController::show/$1', ['as' => 'student.checkout']);
    $routes->post('checkout/(:segment)', 'CheckoutController::start/$1', ['as' => 'student.checkout.start']);
    $routes->get('orders/(:segment)/pay', 'CheckoutController::pay/$1', ['as' => 'student.orders.pay']);
    $routes->post('orders/(:segment)/verify', 'PaymentController::verify/$1', ['as' => 'student.orders.verify']);
    $routes->post('orders/(:segment)/failed', 'PaymentController::failed/$1', ['as' => 'student.orders.failed']);
    $routes->post('orders/(:segment)/refresh', 'PaymentController::refresh/$1', ['as' => 'student.orders.refresh']);
    $routes->get('orders/(:segment)', 'PaymentController::show/$1', ['as' => 'student.orders.show']);
});

// Gateway webhooks: public, CSRF-exempt (see Config\Filters), authenticated by signature.
$routes->post('webhooks/([a-z0-9_]+)', 'WebhookController::handle/$1', ['as' => 'webhooks.receive']);

// --------------------------------------------------------------------
// Admin Dashboard
// --------------------------------------------------------------------
$routes->group('admin', ['namespace' => 'App\Controllers\Admin', 'filter' => ['auth:admin', 'role:admin']], static function (RouteCollection $routes): void {
    $routes->get('/', 'DashboardController::index', ['as' => 'admin.dashboard']);
    $routes->get('profile', 'ProfileController::index', ['as' => 'admin.profile']);
    $routes->post('profile', 'ProfileController::update', ['as' => 'admin.profile.update']);
    $routes->get('password', 'PasswordController::index', ['as' => 'admin.password']);
    $routes->post('password', 'PasswordController::update', ['as' => 'admin.password.update']);
    $routes->get('updates', 'UpdatesController::index', ['as' => 'admin.updates']);
    $routes->post('updates/check', 'UpdatesController::check', ['as' => 'admin.updates.check']);
    $routes->post('updates/install', 'UpdatesController::install', ['as' => 'admin.updates.install']);

    // Courses
    $routes->get('courses', 'CourseController::index', ['as' => 'admin.courses']);
    $routes->post('courses/catalog-testimonials', 'CourseController::catalogTestimonials', ['as' => 'admin.courses.catalog_testimonials']);
    $routes->get('courses/new', 'CourseController::new', ['as' => 'admin.courses.new']);
    $routes->post('courses', 'CourseController::create', ['as' => 'admin.courses.create']);
    $routes->get('courses/(:num)/edit', 'CourseController::edit/$1', ['as' => 'admin.courses.edit']);
    $routes->post('courses/(:num)', 'CourseController::update/$1', ['as' => 'admin.courses.update']);
    $routes->post('courses/(:num)/status', 'CourseController::updateStatus/$1', ['as' => 'admin.courses.status']);
    $routes->post('courses/(:num)/move', 'CourseController::move/$1', ['as' => 'admin.courses.move']);
    $routes->post('courses/(:num)/delete', 'CourseController::delete/$1', ['as' => 'admin.courses.delete']);
    $routes->get('courses/(:num)/preview', 'CourseController::preview/$1', ['as' => 'admin.courses.preview']);
    $routes->get('courses/(:num)/preview/lessons/(:num)', 'CourseController::previewLesson/$1/$2', ['as' => 'admin.courses.preview.lesson']);

    // Curriculum: sections
    $routes->get('courses/(:num)/curriculum', 'CurriculumController::index/$1', ['as' => 'admin.curriculum']);
    $routes->post('courses/(:num)/sections', 'CurriculumController::createSection/$1', ['as' => 'admin.sections.create']);
    $routes->post('courses/(:num)/sections/(:num)', 'CurriculumController::updateSection/$1/$2', ['as' => 'admin.sections.update']);
    $routes->post('courses/(:num)/sections/(:num)/move', 'CurriculumController::moveSection/$1/$2', ['as' => 'admin.sections.move']);
    $routes->post('courses/(:num)/sections/(:num)/delete', 'CurriculumController::deleteSection/$1/$2', ['as' => 'admin.sections.delete']);

    // Curriculum: lessons
    $routes->get('courses/(:num)/lessons/new', 'LessonController::new/$1', ['as' => 'admin.lessons.new']);
    $routes->post('courses/(:num)/lessons', 'LessonController::create/$1', ['as' => 'admin.lessons.create']);
    $routes->get('courses/(:num)/lessons/(:num)/edit', 'LessonController::edit/$1/$2', ['as' => 'admin.lessons.edit']);
    $routes->post('courses/(:num)/lessons/(:num)', 'LessonController::update/$1/$2', ['as' => 'admin.lessons.update']);
    $routes->post('courses/(:num)/lessons/(:num)/move', 'LessonController::move/$1/$2', ['as' => 'admin.lessons.move']);
    $routes->post('courses/(:num)/lessons/(:num)/delete', 'LessonController::delete/$1/$2', ['as' => 'admin.lessons.delete']);
    $routes->get('courses/(:num)/lessons/(:num)/file', 'LessonController::file/$1/$2', ['as' => 'admin.lessons.file']);

    $routes->get('students', 'StudentController::index', ['as' => 'admin.students']);
    $routes->get('enrollments', 'EnrollmentController::index', ['as' => 'admin.enrollments']);
    $routes->post('enrollments', 'EnrollmentController::create', ['as' => 'admin.enrollments.create']);
    $routes->post('enrollments/(:num)/status', 'EnrollmentController::updateStatus/$1', ['as' => 'admin.enrollments.status']);
    $routes->get('orders', 'OrderController::index', ['as' => 'admin.orders']);
    $routes->get('payments', 'PaymentController::index', ['as' => 'admin.payments']);
    $routes->get('payments/(:num)', 'PaymentController::show/$1', ['as' => 'admin.payments.show']);
    // Website content: homepage, built-in pages, custom pages, and the header navigation menu
    $routes->get('homepage', 'HomepageController::index', ['as' => 'admin.homepage']);
    $routes->post('homepage', 'HomepageController::update', ['as' => 'admin.homepage.update']);
    $routes->get('pages/about', 'BuiltInPagesController::about', ['as' => 'admin.pages.about']);
    $routes->post('pages/about', 'BuiltInPagesController::updateAbout', ['as' => 'admin.pages.about.update']);
    $routes->get('pages/contact', 'BuiltInPagesController::contact', ['as' => 'admin.pages.contact']);
    $routes->post('pages/contact', 'BuiltInPagesController::updateContact', ['as' => 'admin.pages.contact.update']);

    // Images inserted through the formatting editor on blog posts and courses.
    $routes->post('content-images', 'ContentImageController::create', ['as' => 'admin.content_images.create']);

    $routes->get('blog', 'BlogController::index', ['as' => 'admin.blog']);
    $routes->get('blog/new', 'BlogController::new', ['as' => 'admin.blog.new']);
    $routes->post('blog', 'BlogController::create', ['as' => 'admin.blog.create']);
    $routes->get('blog/(:num)/edit', 'BlogController::edit/$1', ['as' => 'admin.blog.edit']);
    $routes->post('blog/(:num)', 'BlogController::update/$1', ['as' => 'admin.blog.update']);
    $routes->post('blog/(:num)/delete', 'BlogController::delete/$1', ['as' => 'admin.blog.delete']);

    $routes->get('pages', 'PagesController::index', ['as' => 'admin.pages']);
    $routes->get('pages/new', 'PagesController::new', ['as' => 'admin.pages.new']);
    $routes->post('pages', 'PagesController::create', ['as' => 'admin.pages.create']);
    $routes->get('pages/(:num)/edit', 'PagesController::edit/$1', ['as' => 'admin.pages.edit']);
    $routes->post('pages/(:num)', 'PagesController::update/$1', ['as' => 'admin.pages.update']);
    $routes->post('pages/(:num)/delete', 'PagesController::delete/$1', ['as' => 'admin.pages.delete']);

    $routes->get('navigation', 'NavigationController::index', ['as' => 'admin.navigation']);
    $routes->post('navigation', 'NavigationController::create', ['as' => 'admin.navigation.create']);
    $routes->get('navigation/(:num)/edit', 'NavigationController::edit/$1', ['as' => 'admin.navigation.edit']);
    $routes->post('navigation/(:num)', 'NavigationController::update/$1', ['as' => 'admin.navigation.update']);
    $routes->post('navigation/(:num)/move', 'NavigationController::move/$1', ['as' => 'admin.navigation.move']);
    $routes->post('navigation/(:num)/delete', 'NavigationController::delete/$1', ['as' => 'admin.navigation.delete']);

    // Testimonials (displayed before footer on all public pages)
    $routes->get('testimonials', 'TestimonialsController::index', ['as' => 'admin.testimonials']);
    $routes->post('testimonials/section', 'TestimonialsController::updateSection', ['as' => 'admin.testimonials.section']);
    $routes->get('testimonials/new', 'TestimonialsController::new', ['as' => 'admin.testimonials.new']);
    $routes->post('testimonials', 'TestimonialsController::create', ['as' => 'admin.testimonials.create']);
    $routes->get('testimonials/(:num)/edit', 'TestimonialsController::edit/$1', ['as' => 'admin.testimonials.edit']);
    $routes->post('testimonials/(:num)', 'TestimonialsController::update/$1', ['as' => 'admin.testimonials.update']);
    $routes->post('testimonials/(:num)/move', 'TestimonialsController::move/$1', ['as' => 'admin.testimonials.move']);
    $routes->post('testimonials/(:num)/delete', 'TestimonialsController::delete/$1', ['as' => 'admin.testimonials.delete']);

    // Contact enquiries and outgoing email
    $routes->get('enquiries', 'EnquiriesController::index', ['as' => 'admin.enquiries']);
    $routes->get('enquiries/(:num)', 'EnquiriesController::show/$1', ['as' => 'admin.enquiries.show']);
    $routes->post('enquiries/(:num)/read', 'EnquiriesController::toggleRead/$1', ['as' => 'admin.enquiries.read']);
    $routes->post('enquiries/(:num)/delete', 'EnquiriesController::delete/$1', ['as' => 'admin.enquiries.delete']);

    $routes->get('email', 'EmailSettingsController::index', ['as' => 'admin.email']);
    $routes->post('email', 'EmailSettingsController::update', ['as' => 'admin.email.update']);
    $routes->post('email/test', 'EmailSettingsController::test', ['as' => 'admin.email.test']);

    $routes->get('settings', 'SettingsController::index', ['as' => 'admin.settings']);
    $routes->post('settings', 'SettingsController::update', ['as' => 'admin.settings.update']);

    $routes->get('services', 'ServicesController::index', ['as' => 'admin.services']);
    $routes->get('license', 'ProductLicenseController::index', ['as' => 'admin.license']);
    $routes->post('license', 'ProductLicenseController::activate', ['as' => 'admin.license.activate']);
    $routes->post('license/remove', 'ProductLicenseController::remove', ['as' => 'admin.license.remove']);
    $routes->post('pro-banner/dismiss', 'ProBannerController::dismiss', ['as' => 'admin.pro-banner.dismiss']);

    $routes->get('support', 'SupportController::index', ['as' => 'admin.support']);
    $routes->post('support/login', 'SupportController::login', ['as' => 'admin.support.login']);
    $routes->post('support/connect', 'SupportController::connect', ['as' => 'admin.support.connect']);
    $routes->get('support/callback', 'SupportController::callback', ['as' => 'admin.support.callback']);
    $routes->post('support/logout', 'SupportController::logout', ['as' => 'admin.support.logout']);
    $routes->get('support/tickets/new', 'SupportController::newTicket', ['as' => 'admin.support.new']);
    $routes->post('support/tickets', 'SupportController::create', ['as' => 'admin.support.create']);
    $routes->get('support/tickets/(:segment)', 'SupportController::show/$1', ['as' => 'admin.support.ticket']);
    $routes->post('support/tickets/(:segment)/reply', 'SupportController::reply/$1', ['as' => 'admin.support.reply']);
});
