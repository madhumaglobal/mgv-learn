<?php

namespace App\Database\Seeds;

use App\Models\CourseModel;
use App\Models\CourseSectionModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\OrderModel;
use App\Models\PaymentModel;
use App\Models\UserModel;
use App\Services\EnrollmentService;
use CodeIgniter\Database\Seeder;

/**
 * Seeds realistic sample LMS data.
 *
 * Runs in development and testing. In production it runs only for the web
 * installer (PANKH_SEED_DEMO=1), which is not written into `.env`.
 */
class SampleDataSeeder extends Seeder
{
    public const DEMO_STUDENT_EMAIL    = 'student@pankhlms.local';
    public const DEMO_STUDENT_PASSWORD = 'Student!Dev123';

    public static function demoSeedEnabled(): bool
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT !== 'production') {
            return true;
        }

        $flag = $_ENV['PANKH_SEED_DEMO'] ?? $_SERVER['PANKH_SEED_DEMO'] ?? getenv('PANKH_SEED_DEMO');

        return $flag === '1' || $flag === 'true';
    }

    public function run(): void
    {
        if (! self::demoSeedEnabled()) {
            return;
        }

        $users      = model(UserModel::class);
        $courses    = model(CourseModel::class);
        $sections   = model(CourseSectionModel::class);
        $lessons    = model(LessonModel::class);
        $progress   = model(LessonProgressModel::class);

        $admin = $users->where('role', UserModel::ROLE_ADMIN)->first();

        if ($admin === null) {
            return;
        }

        // 1. Demo student account
        $studentEmail = self::DEMO_STUDENT_EMAIL;
        $student      = $users->findByEmail($studentEmail);

        if ($student === null) {
            $studentId = $users->insert([
                'name'     => 'Aarav Sharma',
                'email'    => $studentEmail,
                'password' => self::DEMO_STUDENT_PASSWORD,
                'role'     => UserModel::ROLE_STUDENT,
                'status'   => UserModel::STATUS_ACTIVE,
            ], true);
            $student = $users->find($studentId);
        }

        // 2. Sample Free Course
        $freeCourse = $courses->findBySlug('getting-started-with-pankh-lms');

        if ($freeCourse === null) {
            $freeCourseId = $courses->insert([
                'title'             => 'Getting Started with Pankh LMS',
                'slug'              => 'getting-started-with-pankh-lms',
                'short_description' => 'Learn how to launch, organize, and deliver your first self-hosted online course.',
                'description'       => 'A practical walkthrough covering course structure, sections, text/video/PDF lessons, and student enrollments.',
                'thumbnail'         => null,
                'price'             => '0.00',
                'sale_price'        => null,
                'access_type'       => CourseModel::ACCESS_FREE,
                'status'            => CourseModel::STATUS_PUBLISHED,
                'published_at'      => gmdate('Y-m-d H:i:s'),
                'created_by'        => $admin['id'],
            ], true);

            $freeCourse = $courses->find($freeCourseId);

            $sectionId = $sections->insert([
                'course_id'   => $freeCourseId,
                'title'       => 'Welcome & Platform Basics',
                'description' => 'Core concepts for instructors and learners.',
                'sort_order'  => 1,
            ], true);

            $lesson1Id = $lessons->insert([
                'course_id'   => $freeCourseId,
                'section_id'  => $sectionId,
                'title'       => 'Welcome to Your Self-Hosted LMS',
                'slug'        => 'welcome-to-your-self-hosted-lms',
                'lesson_type' => LessonModel::TYPE_TEXT,
                'content'     => 'Welcome! This sample text lesson demonstrates structured course delivery in Pankh LMS.',
                'video_url'   => null,
                'attachment'  => null,
                'duration'    => 180,
                'sort_order'  => 1,
                'is_preview'  => 1,
                'status'      => LessonModel::STATUS_PUBLISHED,
            ], true);

            $lessons->insert([
                'course_id'   => $freeCourseId,
                'section_id'  => $sectionId,
                'title'       => 'Course Checklist (PDF Guide)',
                'slug'        => 'course-checklist-pdf-guide',
                'lesson_type' => LessonModel::TYPE_PDF,
                'content'     => 'Downloadable checklist for preparing your course curriculum.',
                'video_url'   => null,
                'attachment'  => service('uploadStorage')->storePdfContents($this->checklistPdf()),
                'duration'    => 300,
                'sort_order'  => 2,
                'is_preview'  => 0,
                'status'      => LessonModel::STATUS_PUBLISHED,
            ]);

            // Enroll sample student in the free course, complete the first lesson and resume from it
            $enrollmentService = new EnrollmentService();
            $enrollment        = $enrollmentService->enrollFree((int) $student['id'], (int) $freeCourseId);
            $progress->markCompleted((int) $student['id'], (int) $freeCourseId, (int) $lesson1Id);
            model(EnrollmentModel::class)->update($enrollment['id'], [
                'last_lesson_id'   => $lesson1Id,
                'last_accessed_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }

        // 3. Sample Paid Course + Transactional Order, Payment & Enrollment
        $paidCourse = $courses->findBySlug('modern-php-and-codeigniter-4');

        if ($paidCourse === null) {
            $paidCourseId = $courses->insert([
                'title'             => 'Modern PHP & CodeIgniter 4',
                'slug'              => 'modern-php-and-codeigniter-4',
                'short_description' => 'Build clean, maintainable web applications with PHP 8.2+ and CodeIgniter 4.',
                'description'       => 'Covers routing, migrations, models, validation, security filters, and shared hosting deployment.',
                'thumbnail'         => null,
                'price'             => '79.00',
                'sale_price'        => '49.00',
                'access_type'       => CourseModel::ACCESS_PAID,
                'status'            => CourseModel::STATUS_PUBLISHED,
                'is_featured'       => 1,
                'published_at'      => gmdate('Y-m-d H:i:s'),
                'created_by'        => $admin['id'],
            ], true);

            $sectionId = $sections->insert([
                'course_id'   => $paidCourseId,
                'title'       => 'Architecture & Database Design',
                'description' => 'Designing clean schemas, migrations, and transactional services.',
                'sort_order'  => 1,
            ], true);

            $lessons->insert([
                'course_id'   => $paidCourseId,
                'section_id'  => $sectionId,
                'title'       => 'Designing Reliable Migrations',
                'slug'        => 'designing-reliable-migrations',
                'lesson_type' => LessonModel::TYPE_VIDEO,
                'content'     => 'Overview of foreign keys, unique constraints, and transactional integrity.',
                'video_url'   => 'https://www.youtube.com/watch?v=M7lc1UVf-VE',
                'attachment'  => null,
                'duration'    => 720,
                'sort_order'  => 1,
                'is_preview'  => 1,
                'status'      => LessonModel::STATUS_PUBLISHED,
            ]);

            $lessons->insert([
                'course_id'   => $paidCourseId,
                'section_id'  => $sectionId,
                'title'       => 'Transactions in Service Classes',
                'slug'        => 'transactions-in-service-classes',
                'lesson_type' => LessonModel::TYPE_TEXT,
                'content'     => "Wrap multi-table writes — such as an order, its payment and the resulting enrollment — in a single database transaction.\n\nIf any step fails, roll everything back so the data never ends up half-written.",
                'video_url'   => null,
                'attachment'  => null,
                'duration'    => 420,
                'sort_order'  => 2,
                'is_preview'  => 0,
                'status'      => LessonModel::STATUS_PUBLISHED,
            ]);

            $this->recordSamplePurchase((int) $student['id'], (int) $paidCourseId);
        }
    }

    /**
     * Sample paid order for the admin screens. Development data only: it is
     * written directly (gateway "manual_sample") and never touches a real gateway.
     */
    private function recordSamplePurchase(int $studentId, int $courseId): void
    {
        $created = service('orders')->createOrder($studentId, [$courseId], 0.00, 'USD');
        $order   = $created['order'];

        $this->db->transStart();

        model(PaymentModel::class)->insert([
            'order_id'         => (int) $order['id'],
            'payment_gateway'  => 'manual_sample',
            'transaction_id'   => 'SAMPLE-TXN-' . gmdate('YmdHis'),
            'amount'           => $order['total'],
            'currency'         => $order['currency'],
            'status'           => PaymentModel::STATUS_CAPTURED,
            'payment_response' => PaymentModel::sanitizeResponse(['method' => 'sample_seed']),
            'paid_at'          => gmdate('Y-m-d H:i:s'),
        ]);

        model(OrderModel::class)->update((int) $order['id'], [
            'id'             => (int) $order['id'],
            'order_number'   => $order['order_number'],
            'payment_status' => OrderModel::PAYMENT_PAID,
            'order_status'   => OrderModel::STATUS_COMPLETED,
        ]);

        service('enrollments')->enrollPaidOrder(model(OrderModel::class)->find((int) $order['id']), $created['items']);

        $this->db->transComplete();
    }

    /**
     * Builds a one-page PDF so the sample PDF lesson has a real file.
     */
    private function checklistPdf(): string
    {
        $lines = [
            '1. Define who the course is for and the outcome they will reach.',
            '2. Group lessons into sections of related topics.',
            '3. Mix text, video, and PDF lessons where each fits best.',
            '4. Mark one or two lessons as free previews.',
            '5. Publish lessons, preview the course, then publish the course.',
        ];

        $stream = "BT /F1 20 Tf 72 730 Td (Course Preparation Checklist) Tj ET\n";
        $y      = 690;

        foreach ($lines as $line) {
            $stream .= sprintf("BT /F1 12 Tf 72 %d Td (%s) Tj ET\n", $y, addcslashes($line, '()\\'));
            $y -= 24;
        }

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream',
        ];

        $pdf     = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
