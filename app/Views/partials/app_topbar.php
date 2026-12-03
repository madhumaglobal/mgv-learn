<?php
/**
 * Top utility bar shared by the student and admin shells.
 *
 * @var string|null               $pageTitle
 * @var array<string, mixed>|null $currentUser
 */
$displayName = (string) ($currentUser['name'] ?? '');
$initial     = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1)) : '?';
?>
<header class="pankh-topbar">
    <div class="d-flex align-items-center gap-3 min-w-0">
        <button type="button" class="btn btn-outline-secondary btn-sm d-lg-none" @click="toggleSidebar()" aria-label="Toggle navigation menu">
            <i class="bi bi-list fs-5 lh-1"></i>
        </button>
        <span class="fw-semibold text-dark text-truncate d-none d-sm-inline"><?= esc($pageTitle ?? '') ?></span>
    </div>

    <div class="d-flex align-items-center gap-3">
        <a href="<?= url_to('web.home') ?>" class="btn btn-outline-secondary btn-sm d-none d-md-inline-flex align-items-center gap-1">
            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>View site
        </a>
        <?php if (! empty($currentUser)): ?>
            <div class="d-flex align-items-center gap-2">
                <span class="pankh-avatar" aria-hidden="true"><?= esc($initial) ?></span>
                <div class="d-none d-sm-block lh-sm">
                    <div class="small fw-semibold text-dark"><?= esc($displayName) ?></div>
                    <div class="small text-muted-ink"><?= esc((string) $currentUser['email']) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</header>
