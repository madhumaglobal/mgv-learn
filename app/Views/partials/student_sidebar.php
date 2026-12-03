<?php
/**
 * Student portal navigation sidebar.
 *
 * @var string|null $activeNav
 */
$activeNav = $activeNav ?? '';
$items     = [
    ['route' => 'student.dashboard', 'key' => 'dashboard', 'icon' => 'bi-grid-1x2', 'label' => 'Dashboard'],
    ['route' => 'student.courses', 'key' => 'courses', 'icon' => 'bi-collection-play', 'label' => 'My Courses'],
    ['route' => 'web.courses', 'key' => 'catalog', 'icon' => 'bi-search', 'label' => 'Browse Courses'],
    ['route' => 'student.profile', 'key' => 'profile', 'icon' => 'bi-person-circle', 'label' => 'My Profile'],
];
?>
<aside class="mgv-sidebar mgv-sidebar--light" :class="{ 'is-open': sidebarOpen }" aria-label="Student navigation">
    <div class="mgv-sidebar__header">
        <?= view('partials/brand_mark', [
            'brandHref' => url_to('student.dashboard'),
            'badge'     => 'Student',
        ]) ?>
        <button type="button" class="btn btn-sm btn-link text-secondary d-lg-none p-1" @click="closeSidebar()" aria-label="Close menu">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <div class="mgv-sidebar__body">
        <nav>
            <?php foreach ($items as $item): ?>
                <a href="<?= url_to($item['route']) ?>" class="mgv-nav-link<?= $activeNav === $item['key'] ? ' active' : '' ?>"<?= $activeNav === $item['key'] ? ' aria-current="page"' : '' ?>>
                    <i class="bi <?= $item['icon'] ?>" aria-hidden="true"></i>
                    <span><?= esc($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
            <a href="<?= url_to('student.profile') ?>#password" class="mgv-nav-link">
                <i class="bi bi-shield-lock" aria-hidden="true"></i>
                <span>Change password</span>
            </a>
            <?= view('partials/logout_form', ['buttonClass' => 'mgv-nav-link mgv-nav-link--button', 'label' => 'Logout']) ?>
        </nav>
    </div>

    <div class="mgv-sidebar__footer">
        <?= esc(config(\Config\MGV::class)->appName) ?>
    </div>
</aside>
