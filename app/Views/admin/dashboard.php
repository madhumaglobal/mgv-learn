<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<?php
$revenueDisplay = $summary['revenue'] === []
    ? format_money(0, $defaultCurrency)
    : implode(' + ', array_map(static fn (array $row): string => format_money($row['amount'], $row['currency']), $summary['revenue']));
?>

<div class="row g-3 g-lg-4 mb-4">
    <div class="col-sm-6 col-xl-4">
        <?= view('partials/stat_card', ['icon' => 'bi-journal-bookmark', 'label' => 'Total courses', 'value' => number_format($summary['total_courses']), 'hint' => null]) ?>
    </div>
    <div class="col-sm-6 col-xl-4">
        <?= view('partials/stat_card', ['icon' => 'bi-broadcast', 'label' => 'Published courses', 'value' => number_format($summary['published_courses']), 'hint' => null]) ?>
    </div>
    <div class="col-sm-6 col-xl-4">
        <?= view('partials/stat_card', ['icon' => 'bi-people', 'label' => 'Total students', 'value' => number_format($summary['total_students']), 'hint' => null]) ?>
    </div>
    <div class="col-sm-6 col-xl-4">
        <?= view('partials/stat_card', ['icon' => 'bi-person-check', 'label' => 'Total enrollments', 'value' => number_format($summary['total_enrollments']), 'hint' => null]) ?>
    </div>
    <div class="col-sm-6 col-xl-4">
        <?= view('partials/stat_card', ['icon' => 'bi-receipt', 'label' => 'Total orders', 'value' => number_format($summary['total_orders']), 'hint' => null]) ?>
    </div>
    <div class="col-sm-6 col-xl-4">
        <?= view('partials/stat_card', ['icon' => 'bi-cash-stack', 'label' => 'Revenue', 'value' => $revenueDisplay, 'hint' => 'From successfully paid orders']) ?>
    </div>
</div>

<div class="row g-3 g-lg-4">
    <div class="col-xl-6">
        <div class="pankh-card h-100">
            <div class="pankh-card__header d-flex align-items-center justify-content-between">
                <h2 class="h6 fw-semibold mb-0">Recent enrollments</h2>
                <a href="<?= url_to('admin.enrollments') ?>" class="small text-decoration-none">View all</a>
            </div>
            <?php if ($recentEnrollments === []): ?>
                <div class="pankh-card__body text-center text-secondary-ink small py-5">No enrollments yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table pankh-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Student</th>
                                <th scope="col">Course</th>
                                <th scope="col">Type</th>
                                <th scope="col" class="text-nowrap">Enrolled</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentEnrollments as $row): ?>
                                <tr>
                                    <td>
                                        <div class="fw-medium"><?= esc($row['student_name']) ?></div>
                                        <div class="small text-muted-ink"><?= esc($row['student_email']) ?></div>
                                    </td>
                                    <td><?= esc($row['course_title']) ?></td>
                                    <td><?= status_badge($row['enrollment_type']) ?></td>
                                    <td class="small text-nowrap"><?= esc(format_datetime($row['enrolled_at'], 'M j, Y')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="pankh-card h-100">
            <div class="pankh-card__header d-flex align-items-center justify-content-between">
                <h2 class="h6 fw-semibold mb-0">Recent orders</h2>
                <a href="<?= url_to('admin.orders') ?>" class="small text-decoration-none">View all</a>
            </div>
            <?php if ($recentOrders === []): ?>
                <div class="pankh-card__body text-center text-secondary-ink small py-5">No orders yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table pankh-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Order</th>
                                <th scope="col">Customer</th>
                                <th scope="col" class="text-end">Total</th>
                                <th scope="col">Payment</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $row): ?>
                                <tr>
                                    <td>
                                        <div class="fw-medium font-monospace small text-nowrap"><?= esc($row['order_number']) ?></div>
                                        <div class="small text-muted-ink"><?= esc(format_datetime($row['created_at'], 'M j, Y')) ?></div>
                                    </td>
                                    <td><?= esc($row['customer_name']) ?></td>
                                    <td class="text-end text-nowrap"><?= esc(format_money($row['total'], $row['currency'])) ?></td>
                                    <td><?= status_badge($row['payment_status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
