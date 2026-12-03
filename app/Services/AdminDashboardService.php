<?php

namespace App\Services;

use App\Models\CourseModel;
use App\Models\OrderModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Aggregated, database-backed metrics for the admin dashboard.
 */
class AdminDashboardService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return array{
     *     total_courses: int,
     *     published_courses: int,
     *     total_students: int,
     *     total_enrollments: int,
     *     total_orders: int,
     *     revenue: list<array{currency: string, amount: float}>
     * }
     */
    public function summary(): array
    {
        return [
            'total_courses'     => $this->db->table('courses')->countAllResults(),
            'published_courses' => $this->db->table('courses')->where('status', CourseModel::STATUS_PUBLISHED)->countAllResults(),
            'total_students'    => $this->db->table('users')->where('role', UserModel::ROLE_STUDENT)->countAllResults(),
            'total_enrollments' => $this->db->table('enrollments')->countAllResults(),
            'total_orders'      => $this->db->table('orders')->countAllResults(),
            'revenue'           => $this->revenueByCurrency(),
        ];
    }

    /**
     * Revenue from orders whose payment succeeded, grouped by currency.
     * Refunded, failed, and pending orders are excluded.
     *
     * @return list<array{currency: string, amount: float}>
     */
    public function revenueByCurrency(): array
    {
        $rows = $this->db->table('orders')
            ->select('currency')
            ->selectSum('total', 'amount')
            ->where('payment_status', OrderModel::PAYMENT_PAID)
            ->groupBy('currency')
            ->orderBy('currency', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'currency' => (string) $row['currency'],
            'amount'   => (float) $row['amount'],
        ], $rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentEnrollments(int $limit = 5): array
    {
        return $this->db->table('enrollments')
            ->select('enrollments.id, enrollments.enrollment_type, enrollments.status, enrollments.enrolled_at')
            ->select('users.name AS student_name, users.email AS student_email, courses.title AS course_title')
            ->join('users', 'users.id = enrollments.user_id')
            ->join('courses', 'courses.id = enrollments.course_id')
            ->orderBy('enrollments.enrolled_at', 'DESC')
            ->orderBy('enrollments.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentOrders(int $limit = 5): array
    {
        return $this->db->table('orders')
            ->select('orders.id, orders.order_number, orders.total, orders.currency, orders.payment_status, orders.order_status, orders.created_at')
            ->select('users.name AS customer_name')
            ->join('users', 'users.id = orders.user_id')
            ->orderBy('orders.created_at', 'DESC')
            ->orderBy('orders.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }
}
