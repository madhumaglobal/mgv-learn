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
<aside class="pankh-sidebar pankh-sidebar--light" :class="{ 'is-open': sidebarOpen }" aria-label="Student navigation">
    <div class="pankh-sidebar__header">
        <?= view('partials/brand_mark', [
            'brandHref' => url_to('student.dashboard'),
            'badge'     => 'Student',
        ]) ?>
        <button type="button" class="btn btn-sm btn-link text-secondary d-lg-none p-1" @click="closeSidebar()" aria-label="Close menu">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <div class="pankh-sidebar__body">
        <nav>
            <?php foreach ($items as $item): ?>
                <a href="<?= url_to($item['route']) ?>" class="pankh-nav-link<?= $activeNav === $item['key'] ? ' active' : '' ?>"<?= $activeNav === $item['key'] ? ' aria-current="page"' : '' ?>>
                    <i class="bi <?= $item['icon'] ?>" aria-hidden="true"></i>
                    <span><?= esc($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
            <?= view('partials/logout_form', ['buttonClass' => 'pankh-nav-link pankh-nav-link--button', 'label' => 'Logout']) ?>
        </nav>
    </div>

    <div class="pankh-sidebar__footer">
        <?= esc(config(\Config\Pankh::class)->appName) ?>
    </div>
</aside>
