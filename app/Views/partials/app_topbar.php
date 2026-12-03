<?php
/**
 * Top utility bar shared by the student and admin shells.
 *
 * @var string|null               $pageTitle
 * @var array<string, mixed>|null $currentUser
 */
$displayName = (string) ($currentUser['name'] ?? '');
$initial     = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1)) : '?';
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
                    <span class="mgv-avatar" aria-hidden="true"><?= esc($initial) ?></span>
                    <span class="d-none d-sm-block lh-sm text-start">
                        <span class="d-block small fw-semibold text-dark"><?= esc($displayName) ?></span>
                        <span class="d-block small text-muted-ink"><?= esc((string) $currentUser['email']) ?></span>
                    </span>
                    <i class="bi bi-chevron-down mgv-account-menu__chevron" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end mgv-account-menu__list">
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
            <div class="d-flex align-items-center gap-2">
                <span class="mgv-avatar" aria-hidden="true"><?= esc($initial) ?></span>
                <div class="d-none d-sm-block lh-sm">
                    <div class="small fw-semibold text-dark"><?= esc($displayName) ?></div>
                    <div class="small text-muted-ink"><?= esc((string) $currentUser['email']) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</header>
