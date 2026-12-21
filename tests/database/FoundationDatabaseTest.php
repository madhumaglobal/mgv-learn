<?php

use App\Database\Seeds\DatabaseSeeder;
use App\Libraries\PasswordHasher;
use App\Libraries\UploadStorage;
use App\Libraries\VideoEmbed;
use App\Models\CourseModel;
use App\Models\CourseSectionModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\PaymentModel;
use App\Models\SettingModel;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\EnrollmentService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Tests\Support\UsesTemporaryUploads;

/**
 * Verifies all 10 MGV Learn migrations, models, constraints, transactional
 * services, password hashing, auth service, and seeders.
 *
 * @internal
 */
final class FoundationDatabaseTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use UsesTemporaryUploads;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTemporaryUploads();
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryUploads();

        parent::tearDown();
    }

    public function testAllTenTablesExistAfterMigration(): void
    {
        $expectedTables = [
            'users',
            'courses',
            'course_sections',
            'lessons',
            'enrollments',
            'orders',
            'order_items',
            'payments',
            'lesson_progress',
            'settings',
            'webhook_events',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(
                $this->db->tableExists($table),
                "Expected table '{$table}' to exist after migration."
            );
        }

        foreach (['apps', 'app_licenses', 'themes', 'theme_licenses'] as $table) {
            $this->assertFalse(
                $this->db->tableExists($table),
                "Expected leftover table '{$table}' to be absent after migration."
            );
        }
    }

    public function testUserModelHashesPasswordAndAuthServiceAuthenticates(): void
    {
        $userModel = model(UserModel::class);
        $hasher    = new PasswordHasher();

        $userId = $userModel->insert([
            'name'     => 'Priya Patel',
            'email'    => '  Priya@Example.com ',
            'password' => 'StrongPass!2026',
            'role'     => UserModel::ROLE_STUDENT,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        $this->assertIsInt($userId);

        $stored = $userModel->find($userId);
        $this->assertSame('priya@example.com', $stored['email']);
        $this->assertNotSame('StrongPass!2026', $stored['password']);
        $this->assertTrue($hasher->verify('StrongPass!2026', $stored['password']));
        $this->assertNotEmpty($stored['created_at']);
        $this->assertNotEmpty($stored['updated_at']);

        $auth   = new AuthService();
        $result = $auth->attempt('priya@example.com', 'StrongPass!2026');

        $this->assertTrue($result->succeeded());
        $this->assertArrayNotHasKey('password', $result->user);
        $this->assertTrue($auth->check());
        $this->assertTrue($auth->hasRole(UserModel::ROLE_STUDENT));
        $this->assertFalse($auth->hasRole(UserModel::ROLE_ADMIN));

        $auth->logout();
        $this->assertFalse($auth->check());
    }

    public function testModelValidationRejectsInvalidRecords(): void
    {
        $userModel = model(UserModel::class);

        $inserted = $userModel->insert([
            'name'     => 'A',
            'email'    => 'not-an-email',
            'password' => 'short',
            'role'     => 'superadmin',
            'status'   => 'unknown',
        ]);

        $this->assertFalse($inserted);
        $errors = $userModel->errors();
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
        $this->assertArrayHasKey('role', $errors);
        $this->assertArrayHasKey('status', $errors);
    }

    public function testDuplicateEnrollmentIsPreventedByServiceAndDatabaseConstraint(): void
    {
        $userModel   = model(UserModel::class);
        $courseModel = model(CourseModel::class);

        $adminId = $userModel->insert([
            'name'     => 'Admin',
            'email'    => 'admin@test.local',
            'password' => 'AdminPass!2026',
            'role'     => UserModel::ROLE_ADMIN,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        $studentId = $userModel->insert([
            'name'     => 'Student',
            'email'    => 'student@test.local',
            'password' => 'StudentPass!2026',
            'role'     => UserModel::ROLE_STUDENT,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        $courseId = $courseModel->insert([
            'title'       => 'Free Starter Course',
            'slug'        => 'free-starter-course',
            'price'       => '0.00',
            'access_type' => CourseModel::ACCESS_FREE,
            'status'      => CourseModel::STATUS_PUBLISHED,
            'created_by'  => $adminId,
        ], true);

        $service    = new EnrollmentService();
        $enrollment = $service->enrollFree($studentId, $courseId);

        $this->assertSame(EnrollmentModel::TYPE_FREE, $enrollment['enrollment_type']);

        // 1. Service-level duplicate prevention
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already enrolled');
        $service->enrollFree($studentId, $courseId);
    }

    public function testDatabaseUniqueConstraintBlocksDirectDuplicateEnrollment(): void
    {
        $userModel       = model(UserModel::class);
        $courseModel     = model(CourseModel::class);
        $enrollmentModel = model(EnrollmentModel::class);

        $userId = $userModel->insert([
            'name'     => 'Learner',
            'email'    => 'learner@test.local',
            'password' => 'LearnerPass!2026',
            'role'     => UserModel::ROLE_STUDENT,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        $courseId = $courseModel->insert([
            'title'       => 'Constraint Test Course',
            'slug'        => 'constraint-test-course',
            'price'       => '0.00',
            'access_type' => CourseModel::ACCESS_FREE,
            'status'      => CourseModel::STATUS_PUBLISHED,
            'created_by'  => $userId,
        ], true);

        $payload = [
            'user_id'         => $userId,
            'course_id'       => $courseId,
            'order_id'        => null,
            'enrollment_type' => EnrollmentModel::TYPE_MANUAL,
            'status'          => EnrollmentModel::STATUS_ACTIVE,
            'enrolled_at'     => gmdate('Y-m-d H:i:s'),
        ];

        $this->assertIsInt($enrollmentModel->insert($payload, true));

        $this->expectException(DatabaseException::class);
        $enrollmentModel->insert($payload);
    }

    public function testOrderServicePricesOrdersFromDatabaseAndPaymentMetadataIsSanitized(): void
    {
        $userModel   = model(UserModel::class);
        $courseModel = model(CourseModel::class);

        $adminId = $userModel->insert([
            'name'     => 'Instructor',
            'email'    => 'instructor@test.local',
            'password' => 'InstructorPass!2026',
            'role'     => UserModel::ROLE_ADMIN,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        $studentId = $userModel->insert([
            'name'     => 'Buyer',
            'email'    => 'buyer@test.local',
            'password' => 'BuyerPass!2026',
            'role'     => UserModel::ROLE_STUDENT,
            'status'   => UserModel::STATUS_ACTIVE,
        ], true);

        $courseId = $courseModel->insert([
            'title'       => 'Paid Masterclass',
            'slug'        => 'paid-masterclass',
            'price'       => '99.00',
            'sale_price'  => '59.00',
            'access_type' => CourseModel::ACCESS_PAID,
            'status'      => CourseModel::STATUS_PUBLISHED,
            'created_by'  => $adminId,
        ], true);

        $created = service('orders')->createOrder($studentId, [$courseId], 9.00, 'USD');

        $this->assertEqualsWithDelta(59.00, (float) $created['order']['subtotal'], 0.001);
        $this->assertEqualsWithDelta(9.00, (float) $created['order']['discount'], 0.001);
        $this->assertEqualsWithDelta(50.00, (float) $created['order']['total'], 0.001);
        $this->assertSame(OrderModel::PAYMENT_PENDING, $created['order']['payment_status']);
        $this->assertCount(1, $created['items']);

        // Sensitive and personal fields never reach stored payment metadata
        $storedResponse = json_decode(PaymentModel::sanitizeResponse([
            'status'        => 'captured',
            'receipt_url'   => 'https://example.com/receipt/123',
            'card_number'   => '4242424242424242',
            'cvv'           => '123',
            'client_secret' => 'pi_secret_xyz',
            'email'         => 'buyer@test.local',
            'contact'       => '+919999999999',
            'vpa'           => 'buyer@upi',
        ]), true);
        $this->assertSame(['status' => 'captured', 'receipt_url' => 'https://example.com/receipt/123'], $storedResponse);
    }

    public function testDatabaseSeederIsIdempotentAndPopulatesSampleData(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // Re-running must remain idempotent

        $this->assertGreaterThanOrEqual(2, model(UserModel::class)->countAllResults());
        $this->assertSame(2, model(CourseModel::class)->countAllResults());
        $this->assertSame(2, model(CourseSectionModel::class)->countAllResults());
        $this->assertSame(4, model(LessonModel::class)->countAllResults());
        $this->assertSame(2, model(EnrollmentModel::class)->countAllResults());
        $this->assertSame(1, model(OrderModel::class)->countAllResults());
        $this->assertSame(1, model(OrderItemModel::class)->countAllResults());
        $this->assertSame(1, model(PaymentModel::class)->countAllResults());
        $this->assertSame(1, model(LessonProgressModel::class)->countAllResults());
        $this->assertSame('MGV Learn', model(SettingModel::class)->getValue('site_name'));

        $pdfLesson = model(LessonModel::class)->where('lesson_type', LessonModel::TYPE_PDF)->first();
        $this->assertNotNull(service('uploadStorage')->path(UploadStorage::LESSON_FILES, $pdfLesson['attachment']));
        $this->assertCount(1, $this->storedFiles(UploadStorage::LESSON_FILES), 'Re-seeding must not store duplicate files');

        $videoLesson = model(LessonModel::class)->where('lesson_type', LessonModel::TYPE_VIDEO)->first();
        $this->assertNotNull(VideoEmbed::parse($videoLesson['video_url']));
    }
}
