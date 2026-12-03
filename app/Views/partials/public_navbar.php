<?php
/**
 * Public website top navigation bar.
 *
 * @var string                    $appName
 * @var string|null               $activeNav
 * @var array<string, mixed>|null $currentUser
 * @var bool|null                 $registrationEnabled
 */
$activeNav   = $activeNav ?? '';
$homeRoute   = ! empty($currentUser) ? \App\Services\AuthService::homeRouteFor((string) $currentUser['role']) : null;
$isAdmin     = ! empty($currentUser) && ($currentUser['role'] ?? '') === 'admin';
$displayName = (string) ($currentUser['name'] ?? '');
// Header links are managed in Admin → Navigation.
$links      = \Config\Services::siteNavigation(false)->menu();
$stripFixed = ! empty($topStripFixed);
?>
<?php if (! $stripFixed): ?>
    <?= view('partials/public_top_strip', [], ['saveData' => false]) ?>
<?php endif; ?>
<header class="mgv-site-header<?= $stripFixed ? ' mgv-site-header--fixed' : ' sticky-top' ?>">
    <?php if ($stripFixed): ?>
        <?= view('partials/public_top_strip', [], ['saveData' => false]) ?>
    <?php endif; ?>
    <nav class="navbar navbar-expand-lg mgv-public-navbar" aria-label="Primary navigation">
        <div class="container">
            <?= view('partials/brand_mark', ['brandHref' => url_to('web.home')]) ?>

            <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mgvPublicNav" aria-controls="mgvPublicNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mgvPublicNav">
                <ul class="navbar-nav mgv-public-nav mx-lg-auto mt-3 mt-lg-0">
                    <?php foreach ($links as $link): ?>
                        <?php
                        $kids        = $link['children'] ?? [];
                        $childActive = $kids !== [] && in_array($activeNav, array_column($kids, 'key'), true);
                        $isActive    = $activeNav === $link['key'] || $childActive;
                        $linkAttrs   = static fn (array $l): string => ' href="' . esc($l['url'], 'attr') . '"' . ($l['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '');
                        ?>
                        <?php if ($kids === []): ?>
                            <li class="nav-item">
                                <a class="nav-link<?= $isActive ? ' active' : '' ?>"<?= $linkAttrs($link) ?><?= $isActive ? ' aria-current="page"' : '' ?>><?= esc($link['label']) ?></a>
                            </li>
                        <?php else: ?>
                            <li class="nav-item dropdown mgv-dropdown<?= $link['url'] !== null ? ' mgv-dropdown--split' : '' ?><?= $isActive ? ' is-active' : '' ?>">
                                <?php if ($link['url'] !== null): ?>
                                    <a class="nav-link mgv-dropdown__link"<?= $linkAttrs($link) ?><?= $activeNav === $link['key'] ? ' aria-current="page"' : '' ?>><?= esc($link['label']) ?></a>
                                    <button type="button" class="nav-link mgv-dropdown__caret" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                        <i class="bi bi-chevron-down mgv-dropdown__chevron" aria-hidden="true"></i><span class="visually-hidden">Show <?= esc($link['label']) ?> menu</span>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="nav-link mgv-dropdown__toggle" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                        <span><?= esc($link['label']) ?></span><i class="bi bi-chevron-down mgv-dropdown__chevron" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                                <ul class="dropdown-menu mgv-dropdown__menu">
                                    <?php foreach ($kids as $kid): ?>
                                        <li><a class="dropdown-item<?= $activeNav === $kid['key'] ? ' active' : '' ?>"<?= $linkAttrs($kid) ?><?= $activeNav === $kid['key'] ? ' aria-current="page"' : '' ?>><?= esc($kid['label']) ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>

                <?php if ($homeRoute === null && (! empty($studentLoginEnabled) || ! empty($headerCta))): ?>
                    <ul class="navbar-nav mgv-public-nav mgv-public-nav--account align-items-lg-center mt-3 mt-lg-0 pb-3 pb-lg-0">
                        <?php if (! empty($studentLoginEnabled)): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?= url_to('web.login') ?>">Sign in</a>
                            </li>
                            <?php if (! empty($registrationEnabled)): ?>
                                <li class="nav-item">
                                    <a class="btn <?= ! empty($headerCta) ? 'btn-outline-primary' : 'btn-primary' ?> btn-sm px-3 py-2" href="<?= url_to('web.register') ?>">Create account</a>
                                </li>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if (! empty($headerCta)): ?>
                            <li class="nav-item">
                                <a class="btn btn-primary btn-sm px-3 py-2" href="<?= esc($headerCta['url'], 'attr') ?>" data-testid="header-cta"<?= $headerCta['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                                    <?= esc($headerCta['label']) ?>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                <?php elseif (! empty($headerCta)): ?>
                    <ul class="navbar-nav mgv-public-nav mgv-public-nav--account align-items-lg-center mt-3 mt-lg-0 pb-3 pb-lg-0">
                        <li class="nav-item">
                            <a class="btn btn-primary btn-sm px-3 py-2" href="<?= esc($headerCta['url'], 'attr') ?>" data-testid="header-cta"<?= $headerCta['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                                <?= esc($headerCta['label']) ?>
                            </a>
                        </li>
                    </ul>
                <?php endif; ?>
            </div>

            <?php if ($homeRoute !== null): ?>
                <div class="dropdown mgv-account-menu mgv-public-account">
                    <button type="button" class="mgv-account-menu__toggle" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" aria-label="Account menu for <?= esc($displayName, 'attr') ?>">
                        <?= view('partials/account_avatar', ['currentUser' => $currentUser, 'displayName' => $displayName]) ?>
                        <span class="d-none d-sm-block small fw-semibold text-dark"><?= esc($displayName) ?></span>
                        <i class="bi bi-chevron-down mgv-account-menu__chevron" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end mgv-account-menu__list">
                        <li>
                            <a class="dropdown-item" href="<?= url_to($homeRoute) ?>">
                                <i class="bi bi-speedometer2" aria-hidden="true"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= $isAdmin ? url_to('admin.profile') : url_to('student.profile') ?>">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <span>Profile</span>
                            </a>
                        </li>
                        <?php if ($isAdmin): ?>
                            <li>
                                <a class="dropdown-item" href="<?= url_to('admin.settings') ?>">
                                    <i class="bi bi-gear" aria-hidden="true"></i>
                                    <span>Settings</span>
                                </a>
                            </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="<?= $isAdmin ? url_to('admin.password') : url_to('student.profile') . '#password' ?>">
                                <i class="bi bi-shield-lock" aria-hidden="true"></i>
                                <span>Change password</span>
                            </a>
                        </li>
                        <li>
                            <?= view('partials/logout_form', ['buttonClass' => 'dropdown-item', 'label' => 'Logout']) ?>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </nav>
</header>
<?php if ($stripFixed): ?>
    <div class="mgv-site-header-spacer" aria-hidden="true"></div>
<?php endif; ?>
