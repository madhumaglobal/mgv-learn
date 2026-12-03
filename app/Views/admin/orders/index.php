<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<?= view('partials/page_header', ['pageTitle' => $pageTitle, 'pageSubtitle' => $pageSubtitle]) ?>

<?php if ($orders === []): ?>
    <?= view('partials/empty_state', [
        'icon'  => 'bi-receipt',
        'title' => 'No orders yet',
        'text'  => 'Orders appear here when students purchase paid courses.',
    ]) ?>
<?php else: ?>
    <div class="pankh-card">
        <div class="table-responsive">
            <table class="table pankh-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Customer</th>
                        <th scope="col" class="text-end">Items</th>
                        <th scope="col" class="text-end">Total</th>
                        <th scope="col">Payment</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-nowrap">Placed</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td class="small text-nowrap">
                                <a href="<?= url_to('admin.payments') . '?' . http_build_query(['q' => $order['order_number']]) ?>" class="fw-medium font-monospace text-decoration-none" title="View payments for this order"><?= esc($order['order_number']) ?></a>
                                <?php if (! empty($order['gateway_order_id'])): ?>
                                    <div class="font-monospace text-muted-ink"><?= esc($order['gateway_order_id']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-medium"><?= esc($order['customer_name']) ?></div>
                                <div class="small text-muted-ink"><?= esc($order['customer_email']) ?></div>
                            </td>
                            <td class="text-end"><?= esc(number_format((int) $order['item_count'])) ?></td>
                            <td class="text-end text-nowrap">
                                <div><?= esc(format_money($order['total'], $order['currency'])) ?></div>
                                <?php if ((float) $order['discount'] > 0): ?>
                                    <div class="small text-muted-ink">−<?= esc(format_money($order['discount'], $order['currency'])) ?> discount</div>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($order['payment_status']) ?></td>
                            <td><?= status_badge($order['order_status']) ?></td>
                            <td class="small text-nowrap"><?= esc(format_datetime($order['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pager->getPageCount() > 1): ?>
        <div class="mt-4"><?= $pager->links('default', 'bootstrap') ?></div>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
