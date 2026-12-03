<?php

namespace App\Controllers;

use App\Exceptions\CheckoutException;
use App\Libraries\PasswordPolicy;
use App\Libraries\Payments\PaymentGatewayException;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\OrderModel;
use App\Models\UserModel;
use App\Services\AuthResult;
use App\Services\AuthService;
use App\Services\OrderService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Course checkout: supports guest checkout (auto-creating a student account or
 * signing into an existing one) as well as signed-in student order creation
 * and the page that opens the gateway's checkout. Never marks anything as paid.
 */
class CheckoutController extends BaseController
{
    private const MAX_REGISTER_ATTEMPTS_PER_IP = 10;
    private const REGISTER_DECAY_SECONDS       = 3600;

    public function guestShow(string $slug): string|RedirectResponse
    {
        $course = $this->findCourse($slug);

        if (($redirect = $this->redirectSignedInForGuestCheckout($course)) !== null) {
            return $redirect;
        }

        if (CourseModel::isExternal($course)) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'Use the link on the course page to continue.');
        }

        if (! $this->settings->studentLoginEnabled() || ! $this->settings->gatewayCheckoutEnabled()) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'Online checkout is not available for this course.');
        }

        if ($course['access_type'] !== CourseModel::ACCESS_PAID) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'This course is free. Select “Enroll for free” to join.');
        }

        $gateway     = service('payments')->default();
        $errors      = validation_errors();
        $hasLoginErr = isset($errors['login_email']) || isset($errors['login_password']) || old('login_email', '', false) !== '';
        $mode        = (! $this->settings->registrationEnabled() || $this->request->getGet('mode') === 'login' || $hasLoginErr)
            ? 'login'
            : 'register';

        return $this->render('checkout/guest', [
            'pageTitle'    => 'Checkout · ' . $course['title'],
            'activeNav'    => 'courses',
            'course'       => $course,
            'amount'       => model(CourseModel::class)->effectivePrice($course),
            'currency'     => $this->currency(),
            'gatewayLabel' => $gateway->label(),
            'available'    => $gateway->isConfigured(),
            'contactUrl'   => url_to('web.contact') . '?' . http_build_query(['course' => $course['slug']]),
            'mode'         => $mode,
        ]);
    }

    /**
     * Automatically creates a new student account during guest checkout and starts
     * payment. If an account already exists for the email, sends the user to
     * sign in cleanly on the checkout page with their email prefilled.
     */
    public function guestStart(string $slug): RedirectResponse
    {
        $course = $this->findCourse($slug);

        if (($redirect = $this->redirectSignedInForGuestCheckout($course)) !== null) {
            return $redirect;
        }

        $checkoutUrl = url_to('web.checkout', $course['slug']);

        if (CourseModel::isExternal($course)) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'Use the link on the course page to continue.');
        }

        if (! $this->settings->studentLoginEnabled() || ! $this->settings->gatewayCheckoutEnabled()) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'Online checkout is not available for this course.');
        }

        if ($course['access_type'] !== CourseModel::ACCESS_PAID) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'This course is free. Select “Enroll for free” to join.');
        }

        if (! $this->settings->registrationEnabled()) {
            return redirect()->to($checkoutUrl . '?mode=login')
                ->with('info', 'New account registration is currently closed. Sign in with an existing student account to purchase.');
        }

        if (! service('payments')->default()->isConfigured()) {
            return redirect()->to($checkoutUrl)
                ->with('error', 'Online payments are not available right now. Please try again later.');
        }

        $limiter  = service('rateLimiter');
        $limitKey = 'register:ip:' . $this->request->getIPAddress();

        if ($limiter->tooManyAttempts($limitKey, self::MAX_REGISTER_ATTEMPTS_PER_IP)) {
            return $this->redirectWithInput($checkoutUrl, [], 'Too many registration attempts. Please try again later.');
        }

        $limiter->hit($limitKey, self::REGISTER_DECAY_SECONDS);

        $post = (array) $this->request->getPost();

        if (isset($post['email']) && is_string($post['email'])) {
            $post['email'] = strtolower(trim($post['email']));
        }

        if (isset($post['name']) && is_string($post['name'])) {
            $post['name'] = trim($post['name']);
        }

        $rules = [
            'name'     => ['label' => 'Full name', 'rules' => 'required|string|min_length[2]|max_length[150]'],
            'email'    => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[191]'],
            'password' => PasswordPolicy::rules('Password'),
        ];

        if (! $this->validateData($post, $rules)) {
            return $this->redirectWithInput($checkoutUrl);
        }

        $data  = $this->validator->getValidated();
        $users = model(UserModel::class);

        if ($users->findByEmail($data['email']) !== null) {
            return $this->redirectExistingAccountToLogin($checkoutUrl, $data['email']);
        }

        $userId = $users->insert([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => $data['password'],
            'role'     => UserModel::ROLE_STUDENT,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        if ($userId === false) {
            if ($users->findByEmail($data['email']) !== null) {
                return $this->redirectExistingAccountToLogin($checkoutUrl, $data['email']);
            }

            return $this->redirectWithInput($checkoutUrl, $users->errors());
        }

        $user = $users->find($userId);
        $this->auth->login($user);

        return $this->beginOrderAndRedirect($user, $course);
    }

    /**
     * Signs in an existing student from the checkout page and starts payment
     * (or opens the course directly if they are already enrolled).
     */
    public function guestLogin(string $slug): RedirectResponse
    {
        $course = $this->findCourse($slug);

        if (($redirect = $this->redirectSignedInForGuestCheckout($course)) !== null) {
            return $redirect;
        }

        $checkoutUrl  = url_to('web.checkout', $course['slug']);
        $loginFormUrl = $checkoutUrl . '?mode=login';

        if (CourseModel::isExternal($course)) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'Use the link on the course page to continue.');
        }

        if (! $this->settings->studentLoginEnabled() || ! $this->settings->gatewayCheckoutEnabled()) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'Online checkout is not available for this course.');
        }

        if ($course['access_type'] !== CourseModel::ACCESS_PAID) {
            return redirect()->to(url_to('web.courses.show', $course['slug']) . '#enroll')
                ->with('info', 'This course is free. Select “Enroll for free” to join.');
        }

        if (! service('payments')->default()->isConfigured()) {
            return redirect()->to($checkoutUrl)
                ->with('error', 'Online payments are not available right now. Please try again later.');
        }

        $rules = [
            'login_email'    => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[191]'],
            'login_password' => ['label' => 'Password', 'rules' => 'required|max_length[255]'],
        ];

        if (! $this->validateData((array) $this->request->getPost(), $rules)) {
            return $this->redirectWithInput($loginFormUrl);
        }

        $data     = $this->validator->getValidated();
        $email    = strtolower(trim((string) $data['login_email']));
        $ip       = $this->request->getIPAddress();
        $throttle = service('loginThrottle');

        $wait = $throttle->lockedFor($email, $ip);

        if ($wait > 0) {
            $minutes = (int) ceil($wait / 60);

            return $this->redirectWithInput(
                $loginFormUrl,
                [],
                "Too many failed sign-in attempts. Please try again in {$minutes} minute(s)."
            );
        }

        $result = $this->auth->attempt($email, (string) $data['login_password'], [UserModel::ROLE_STUDENT]);

        if (! $result->succeeded()) {
            $throttle->recordFailure($email, $ip);

            $message = $result->status === AuthResult::INACTIVE
                ? 'This account is not active. Please contact the site administrator.'
                : 'Invalid email or password.';

            return $this->redirectWithInput($loginFormUrl, [], $message);
        }

        $throttle->clear($email, $ip);

        if (($redirect = $this->redirectIfNotPurchasable($course)) !== null) {
            return $redirect;
        }

        return $this->beginOrderAndRedirect($result->user, $course);
    }

    public function show(string $slug): string|RedirectResponse
    {
        $course = $this->findCourse($slug);

        if (($redirect = $this->redirectIfNotPurchasable($course)) !== null) {
            return $redirect;
        }

        $gateway = service('payments')->default();

        return $this->render('checkout/show', [
            'pageTitle'    => 'Checkout',
            'activeNav'    => 'catalog',
            'course'       => $course,
            'amount'       => model(CourseModel::class)->effectivePrice($course),
            'currency'     => $this->currency(),
            'customer'     => $this->auth->user(),
            'gatewayLabel' => $gateway->label(),
            'available'    => $gateway->isConfigured(),
            'contactUrl'   => url_to('web.contact') . '?' . http_build_query(['course' => $course['slug']]),
        ]);
    }

    /**
     * Creates (or reuses) the order and its gateway order, then sends the
     * student to the payment page. Repeated submits reuse the same order.
     */
    public function start(string $slug): RedirectResponse
    {
        $course = $this->findCourse($slug);

        if (($redirect = $this->redirectIfNotPurchasable($course)) !== null) {
            return $redirect;
        }

        return $this->beginOrderAndRedirect($this->auth->user(), $course);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $course
     */
    private function beginOrderAndRedirect(array $user, array $course): RedirectResponse
    {
        try {
            $order = $this->orders()->startCheckout($user, $course, $this->currency())['order'];
        } catch (CheckoutException $e) {
            return redirect()->to(url_to('student.checkout', $course['slug']))->with('error', $e->getMessage());
        } catch (PaymentGatewayException $e) {
            log_message('error', 'Starting checkout for course {course} failed: {message}', ['course' => $course['id'], 'message' => $e->getMessage()]);

            return redirect()->to(url_to('student.checkout', $course['slug']))
                ->with('error', 'We could not start the payment right now. Please try again in a moment.');
        }

        if ($order['payment_status'] === OrderModel::PAYMENT_PAID) {
            return redirect()->to(url_to('student.orders.show', $order['order_number']));
        }

        return redirect()->to(url_to('student.orders.pay', $order['order_number']));
    }

    /**
     * @param array<string, mixed> $course
     */
    private function redirectSignedInForGuestCheckout(array $course): ?RedirectResponse
    {
        $user = $this->auth->user();

        if ($user === null) {
            return null;
        }

        if ($user['role'] === UserModel::ROLE_STUDENT) {
            return redirect()->to(url_to('student.checkout', $course['slug']));
        }

        return redirect()->to(url_to(AuthService::homeRouteFor((string) $user['role'])))
            ->with('error', 'Only student accounts can buy courses.');
    }

    private function redirectExistingAccountToLogin(string $checkoutUrl, string $email): RedirectResponse
    {
        session()->setFlashdata('_ci_old_input', ['get' => [], 'post' => ['login_email' => $email]]);

        return redirect()->to($checkoutUrl . '?mode=login')
            ->with('info', 'An account with this email already exists. Please sign in to continue your purchase.');
    }

    /**
     * Opens the gateway checkout for an unpaid order. The browser receives the
     * public key and gateway order ID only; the amount is fixed by that order.
     */
    public function pay(string $orderNumber): string|RedirectResponse
    {
        $order  = $this->orders()->orderForUser($orderNumber, (int) $this->auth->id()) ?? throw PageNotFoundException::forPageNotFound();
        $course = $this->orders()->courseFor($order);

        if ($order['payment_status'] === OrderModel::PAYMENT_PAID) {
            return redirect()->to(url_to('student.orders.show', $order['order_number']));
        }

        if ($order['order_status'] !== OrderModel::STATUS_PENDING || empty($order['gateway_order_id'])) {
            return $course !== null
                ? redirect()->to(url_to('student.checkout', $course['slug']))->with('info', 'Please start the checkout again.')
                : redirect()->to(url_to('web.courses'));
        }

        $gateway = service('payments')->gateway((string) $order['payment_gateway']);
        $failed  = $order['payment_status'] === OrderModel::PAYMENT_FAILED;

        return $this->render('checkout/pay', [
            'pageTitle'     => 'Complete your payment',
            'activeNav'     => 'catalog',
            'order'         => $order,
            'course'        => $course,
            'customer'      => $this->auth->user(),
            'gatewayLabel'  => $gateway->label(),
            'available'     => $gateway->isConfigured(),
            'scriptUrl'     => $gateway->checkoutScriptUrl(),
            'failureReason' => $failed ? $this->orders()->lastFailureReason($order) : null,
            'autoOpen'      => ! $failed && session()->getFlashdata('error') === null,
            'options'       => $gateway->checkoutOptions($order, $this->auth->user(), [
                'business_name' => (string) $this->settings->get('site_name', $this->pankh->appName),
                'description'   => $course['title'] ?? ('Order ' . $order['order_number']),
                'theme_color'   => $this->settings->brandColor(),
            ]),
        ]);
    }

    /**
     * @param array<string, mixed> $course
     */
    private function redirectIfNotPurchasable(array $course): ?RedirectResponse
    {
        $courseUrl  = url_to('web.courses.show', $course['slug']);
        $enrollment = service('learning')->enrollment((int) $this->auth->id(), (int) $course['id']);

        if (EnrollmentModel::grantsAccess($enrollment)) {
            return redirect()->to(url_to('student.learn', $course['slug']))->with('info', 'You are already enrolled in this course.');
        }

        if ($enrollment !== null) {
            return redirect()->to($courseUrl)->with('error', 'Your access to this course is suspended. Please contact us.');
        }

        if (CourseModel::isExternal($course)) {
            return redirect()->to($courseUrl . '#enroll')->with('info', 'Use the link on the course page to continue.');
        }

        if (! $this->settings->gatewayCheckoutEnabled() || ! $this->settings->studentLoginEnabled()) {
            return redirect()->to($courseUrl . '#enroll')->with('info', 'Online checkout is not available for this course.');
        }

        if ($course['access_type'] !== CourseModel::ACCESS_PAID) {
            return redirect()->to($courseUrl . '#enroll')->with('info', 'This course is free. Select “Enroll for free” to join.');
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function findCourse(string $slug): array
    {
        return model(CourseModel::class)->findPublishedBySlug($slug) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function currency(): string
    {
        return strtoupper((string) $this->settings->get('default_currency', 'USD'));
    }

    private function orders(): OrderService
    {
        return service('orders');
    }
}
