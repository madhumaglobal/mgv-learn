<?php
/**
 * Admin dashboard navigation sidebar.
 *
 * @var string|null $activeNav
 */
$activeNav = $activeNav ?? '';

try {
    $unreadEnquiries = model(\App\Models\ContactMessageModel::class)->unreadCount();
} catch (\Throwable $e) {
    $unreadEnquiries = 0; // The enquiries table may not exist until migrations have run.
}
$availableUpdate = service('updateCheck')->availableUpdate();
service('installationReport')->report();
$items            = [
    ['route' => 'admin.dashboard', 'key' => 'dashboard', 'icon' => 'bi-speedometer2', 'label' => 'Dashboard'],
    ['route' => 'admin.updates', 'key' => 'updates', 'icon' => 'bi-arrow-clockwise', 'label' => 'Updates', 'badge' => $availableUpdate !== null ? 1 : 0, 'badgeLabel' => ' update available'],
    ['route' => 'admin.courses', 'key' => 'courses', 'icon' => 'bi-journal-bookmark', 'label' => 'Courses'],
    ['route' => 'admin.students', 'key' => 'students', 'icon' => 'bi-people', 'label' => 'Students'],
    ['route' => 'admin.enrollments', 'key' => 'enrollments', 'icon' => 'bi-person-check', 'label' => 'Enrollments'],
    ['route' => 'admin.orders', 'key' => 'orders', 'icon' => 'bi-receipt', 'label' => 'Orders'],
    ['route' => 'admin.payments', 'key' => 'payments', 'icon' => 'bi-credit-card', 'label' => 'Payments'],
    ['route' => 'admin.enquiries', 'key' => 'enquiries', 'icon' => 'bi-inbox', 'label' => 'Enquiries', 'badge' => $unreadEnquiries],
    ['route' => 'admin.pages', 'key' => 'pages', 'icon' => 'bi-file-earmark-text', 'label' => 'Pages'],
    ['route' => 'admin.blog', 'key' => 'blog', 'icon' => 'bi-newspaper', 'label' => 'Blog'],
    ['route' => 'admin.testimonials', 'key' => 'testimonials', 'icon' => 'bi-chat-quote', 'label' => 'Testimonials'],
    ['route' => 'admin.navigation', 'key' => 'navigation', 'icon' => 'bi-signpost-split', 'label' => 'Navigation'],
    ['route' => 'admin.email', 'key' => 'email', 'icon' => 'bi-envelope-at', 'label' => 'Email'],
    ['route' => 'admin.support', 'key' => 'support', 'icon' => 'bi-life-preserver', 'label' => 'Support'],
    ['route' => 'admin.license', 'key' => 'license', 'icon' => 'bi-award', 'label' => 'Pro license'],
];
?>
<aside class="mgv-sidebar mgv-sidebar--dark" :class="{ 'is-open': sidebarOpen }" aria-label="Admin navigation">
    <div class="mgv-sidebar__header">
        <?= view('partials/brand_mark', [
            'brandHref' => url_to('admin.dashboard'),
            'inverse'   => true,
            'badge'     => 'Admin',
        ]) ?>
        <button type="button" class="btn btn-sm btn-link text-light d-lg-none p-1" @click="closeSidebar()" aria-label="Close menu">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <div class="mgv-sidebar__body">
        <nav>
            <?php foreach ($items as $item): ?>
                <?php
                $href = ! empty($item['href'])
                    ? (string) $item['href']
                    : url_to((string) $item['route']);
                $icon = (string) ($item['icon'] ?? 'bi-puzzle');
                ?>
                <a href="<?= esc($href) ?>" class="mgv-nav-link<?= $activeNav === $item['key'] ? ' active' : '' ?>"<?= $activeNav === $item['key'] ? ' aria-current="page"' : '' ?>>
                    <i class="bi <?= esc($icon) ?>" aria-hidden="true"></i>
                    <span><?= esc($item['label']) ?></span>
                    <?php if (! empty($item['badge'])): ?>
                        <span class="badge <?= ($item['key'] ?? '') === 'updates' ? 'text-bg-warning' : 'text-bg-primary' ?> rounded-pill ms-auto"><?= (int) $item['badge'] ?><span class="visually-hidden"><?= esc($item['badgeLabel'] ?? ' unread') ?></span></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</aside>
