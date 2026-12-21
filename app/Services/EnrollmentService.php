<?php

namespace App\Services;

use App\Exceptions\EnrollmentException;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Events\Events;
use Config\Database;
use RuntimeException;

/**
 * Transactional enrollment service preventing duplicate enrollments.
 *
 * Paid courses are only enrolled through OrderService (captured, verified
 * payment, via enrollPaidOrder()) or by an admin through enrollManual().
 */
class EnrollmentService
{
    /**
     * Statuses an admin can set on an existing enrollment.
     */
    public const ADMIN_STATUSES = [EnrollmentModel::STATUS_ACTIVE, EnrollmentModel::STATUS_SUSPENDED];

    private BaseConnection $db;
    private CourseModel $courses;
    private EnrollmentModel $enrollments;
    private UserModel $users;

    public function __construct(
        ?BaseConnection $db = null,
        ?CourseModel $courses = null,
        ?EnrollmentModel $enrollments = null,
        ?UserModel $users = null,
    ) {
        $this->db          = $db ?? Database::connect();
        $this->courses     = $courses ?? model(CourseModel::class);
        $this->enrollments = $enrollments ?? model(EnrollmentModel::class);
        $this->users       = $users ?? model(UserModel::class);
    }

    /**
     * Enrolls a student in a published free course inside a database transaction.
     *
     * @return array<string, mixed>
     *
     * @throws EnrollmentException
     */
    public function enrollFree(int $userId, int $courseId): array
    {
        $this->assertStudent($userId);

        $course = $this->courses->find($courseId);

        if ($course === null || $course['status'] !== CourseModel::STATUS_PUBLISHED) {
            throw new EnrollmentException('This course is not available for enrollment.');
        }

        if ($course['access_type'] !== CourseModel::ACCESS_FREE) {
            throw new EnrollmentException('This course requires purchase before enrollment.');
        }

        return $this->createEnrollmentTransactional($userId, $courseId, null, EnrollmentModel::TYPE_FREE);
    }

    /**
     * Manually enrolls a student in any course, free or paid (admin action).
     *
     * @return array<string, mixed>
     *
     * @throws EnrollmentException
     */
    public function enrollManual(int $userId, int $courseId): array
    {
        $this->assertStudent($userId);

        if ($this->courses->find($courseId) === null) {
            throw new EnrollmentException('Course not found.');
        }

        return $this->createEnrollmentTransactional($userId, $courseId, null, EnrollmentModel::TYPE_MANUAL);
    }

    /**
     * Grants purchase enrollments for every course in a paid order. Idempotent:
     * a course the student can already access is skipped, so a repeated call
     * never enrolls twice. Must run inside the caller's order transaction.
     *
     * @param array<string, mixed>       $order Paid order row
     * @param list<array<string, mixed>> $items Its order_items rows
     *
     * @return list<array<string, mixed>> Enrollments created by this call
     */
    public function enrollPaidOrder(array $order, array $items): array
    {
        if ($items === []) {
            throw new RuntimeException('Order ' . $order['order_number'] . ' has no items to enroll.');
        }

        $userId  = (int) $order['user_id'];
        $created = [];

        foreach ($items as $item) {
            $courseId = (int) $item['course_id'];
            $existing = $this->enrollments->findByUserAndCourse($userId, $courseId);

            if ($existing !== null) {
                if (! EnrollmentModel::grantsAccess($existing)) {
                    log_message('warning', 'Paid order {order} covers course {course}, but the student\'s enrollment is {status}; left unchanged for an admin to review.', [
                        'order' => $order['order_number'], 'course' => $courseId, 'status' => $existing['status'],
                    ]);
                }

                continue;
            }

            $enrollmentId = $this->enrollments->insert([
                'user_id'         => $userId,
                'course_id'       => $courseId,
                'order_id'        => (int) $order['id'],
                'enrollment_type' => EnrollmentModel::TYPE_PURCHASE,
                'status'          => EnrollmentModel::STATUS_ACTIVE,
                'enrolled_at'     => gmdate('Y-m-d H:i:s'),
            ], true);

            if ($enrollmentId === false) {
                throw new RuntimeException('Failed to create purchase enrollment: ' . implode(' ', $this->enrollments->errors()));
            }

            $enrollment = $this->enrollments->find($enrollmentId);
            $created[]  = $enrollment;
            Events::trigger('mgv.enrollment.created', $enrollment);
        }

        return $created;
    }

    /**
     * Suspends or restores a student's access to a course (admin action).
     *
     * @throws EnrollmentException
     */
    public function changeStatus(int $enrollmentId, string $status): void
    {
        if (! in_array($status, self::ADMIN_STATUSES, true)) {
            throw new EnrollmentException('Choose a valid enrollment status.');
        }

        if ($this->enrollments->find($enrollmentId) === null) {
            throw new EnrollmentException('Enrollment not found.');
        }

        if (! $this->enrollments->update($enrollmentId, ['status' => $status])) {
            throw new RuntimeException('Enrollment status update failed: ' . implode(' ', $this->enrollments->errors()));
        }
    }

    /**
     * @throws EnrollmentException
     */
    private function assertStudent(int $userId): void
    {
        $user = $this->users->find($userId);

        if ($user === null || $user['role'] !== UserModel::ROLE_STUDENT) {
            throw new EnrollmentException('Only student accounts can be enrolled in courses.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function createEnrollmentTransactional(int $userId, int $courseId, ?int $orderId, string $type): array
    {
        $this->db->transBegin();

        try {
            $existing = $this->enrollments->findByUserAndCourse($userId, $courseId);

            if ($existing !== null) {
                throw new EnrollmentException(EnrollmentModel::grantsAccess($existing)
                    ? 'This student is already enrolled in this course.'
                    : 'This student already has a suspended enrollment in this course. Restore it instead of enrolling again.');
            }

            $defaultStatus = service('siteSettings')->defaultEnrollmentStatus();

            $enrollmentId = $this->enrollments->insert([
                'user_id'         => $userId,
                'course_id'       => $courseId,
                'order_id'        => $orderId,
                'enrollment_type' => $type,
                'status'          => $defaultStatus,
                'enrolled_at'     => gmdate('Y-m-d H:i:s'),
            ], true);

            if ($enrollmentId === false || $this->db->transStatus() === false) {
                throw new RuntimeException('Failed to create enrollment record.');
            }

            $this->db->transCommit();

            $enrollment = $this->enrollments->find($enrollmentId);
            Events::trigger('mgv.enrollment.created', $enrollment);

            return $enrollment;
        } catch (DatabaseException $e) {
            $this->db->transRollback();

            // The unique (user_id, course_id) key rejected a concurrent duplicate.
            if ($this->enrollments->findByUserAndCourse($userId, $courseId) !== null) {
                throw new EnrollmentException('This student is already enrolled in this course.', 0, $e);
            }

            throw $e;
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }
}
