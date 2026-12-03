<?php
/**
 * Top utility bar shared by the student and admin shells.
 *
 * @var string|null               $pageTitle
 * @var array<string, mixed>|null $currentUser
 */
$displayName = (string) ($currentUser['name'] ?? '');
$isAdmin     = ! empty($currentUser) && ($currentUser['role'] ?? '') === 'admin';
$activeNav   = $activeNav ?? '';
?>
<header class="mgv-topbar">
    <div class="d-flex align-items-center gap-3 min-w-0">
        <button type="button" class="btn btn-outline-secondary btn-sm d-lg-none" @click="toggleSidebar()" aria-label="Toggle navigation menu">
            <i class="bi bi-list fs-5 lh-1"></i>
        </button>
        <span class="fw-semibold text-dark text-truncate d-none d-sm-inline"><?= esc($pageTitle ?? '') ?></span>
    </div>

    <div class="d-flex align-items-center gap-3">
        <a href="<?= url_to('web.home') ?>" class="btn btn-outline-secondary btn-sm d-none d-md-inline-flex align-items-center gap-1"<?= $isAdmin ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>View site
        </a>
        <?php if ($isAdmin): ?>
            <div class="dropdown mgv-account-menu">
                <button type="button" class="mgv-account-menu__toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu for <?= esc($displayName, 'attr') ?>">
                    <?= view('partials/account_avatar', ['currentUser' => $currentUser, 'displayName' => $displayName]) ?>
                    <span class="d-none d-sm-block small fw-semibold text-dark"><?= esc($displayName) ?></span>
                    <i class="bi bi-chevron-down mgv-account-menu__chevron" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end mgv-account-menu__list">
                    <li>
                        <a class="dropdown-item<?= $activeNav === 'profile' ? ' active' : '' ?>" href="<?= url_to('admin.profile') ?>"<?= $activeNav === 'profile' ? ' aria-current="page"' : '' ?>>
                            <i class="bi bi-person" aria-hidden="true"></i>
                            <span>Profile</span>
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item<?= $activeNav === 'settings' ? ' active' : '' ?>" href="<?= url_to('admin.settings') ?>"<?= $activeNav === 'settings' ? ' aria-current="page"' : '' ?>>
                            <i class="bi bi-gear" aria-hidden="true"></i>
                            <span>Settings</span>
                        </a>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a class="dropdown-item" href="<?= url_to('admin.password') ?>">
                            <i class="bi bi-shield-lock" aria-hidden="true"></i>
                            <span>Change password</span>
                        </a>
                    </li>
                    <li>
                        <?= view('partials/logout_form', ['buttonClass' => 'dropdown-item', 'label' => 'Logout']) ?>
                    </li>
                </ul>
            </div>
        <?php elseif (! empty($currentUser)): ?>
            <a href="<?= url_to('student.profile') ?>" class="d-flex align-items-center gap-2 text-decoration-none">
                <?= view('partials/account_avatar', ['currentUser' => $currentUser, 'displayName' => $displayName]) ?>
                <span class="d-none d-sm-block small fw-semibold text-dark"><?= esc($displayName) ?></span>
            </a>
        <?php endif; ?>
    </div>
</header>
