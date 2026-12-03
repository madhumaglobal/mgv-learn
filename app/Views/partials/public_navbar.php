<?php
/**
 * Public website top navigation bar.
 *
 * @var string                    $appName
 * @var string|null               $activeNav
 * @var array<string, mixed>|null $currentUser
 * @var bool|null                 $registrationEnabled
 */
$activeNav = $activeNav ?? '';
$homeRoute = ! empty($currentUser) ? \App\Services\AuthService::homeRouteFor((string) $currentUser['role']) : null;
$isStudent = ! empty($currentUser) && $currentUser['role'] === 'student';
// Header links are managed in Admin → Navigation.
$links      = \Config\Services::siteNavigation(false)->menu();
$stripFixed = ! empty($topStripFixed);
?>
<?php if (! $stripFixed): ?>
    <?= view('partials/public_top_strip', [], ['saveData' => false]) ?>
<?php endif; ?>
<header class="pankh-site-header<?= $stripFixed ? ' pankh-site-header--fixed' : ' sticky-top' ?>">
    <?php if ($stripFixed): ?>
        <?= view('partials/public_top_strip', [], ['saveData' => false]) ?>
    <?php endif; ?>
    <nav class="navbar navbar-expand-lg pankh-public-navbar" aria-label="Primary navigation">
        <div class="container">
            <?= view('partials/brand_mark', ['brandHref' => url_to('web.home')]) ?>

            <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#pankhPublicNav" aria-controls="pankhPublicNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="pankhPublicNav">
                <ul class="navbar-nav pankh-public-nav mx-lg-auto mt-3 mt-lg-0">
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
                            <li class="nav-item dropdown pankh-dropdown<?= $link['url'] !== null ? ' pankh-dropdown--split' : '' ?><?= $isActive ? ' is-active' : '' ?>">
                                <?php if ($link['url'] !== null): ?>
                                    <a class="nav-link pankh-dropdown__link"<?= $linkAttrs($link) ?><?= $activeNav === $link['key'] ? ' aria-current="page"' : '' ?>><?= esc($link['label']) ?></a>
                                    <button type="button" class="nav-link pankh-dropdown__caret" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                        <i class="bi bi-chevron-down pankh-dropdown__chevron" aria-hidden="true"></i><span class="visually-hidden">Show <?= esc($link['label']) ?> menu</span>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="nav-link pankh-dropdown__toggle" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                        <span><?= esc($link['label']) ?></span><i class="bi bi-chevron-down pankh-dropdown__chevron" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                                <ul class="dropdown-menu pankh-dropdown__menu">
                                    <?php foreach ($kids as $kid): ?>
                                        <li><a class="dropdown-item<?= $activeNav === $kid['key'] ? ' active' : '' ?>"<?= $linkAttrs($kid) ?><?= $activeNav === $kid['key'] ? ' aria-current="page"' : '' ?>><?= esc($kid['label']) ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>

                <?php if ($homeRoute !== null || ! empty($studentLoginEnabled) || ! empty($headerCta)): ?>
                    <ul class="navbar-nav pankh-public-nav pankh-public-nav--account align-items-lg-center mt-3 mt-lg-0 pb-3 pb-lg-0">
                        <?php if ($homeRoute !== null): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?= url_to($isStudent ? 'student.courses' : $homeRoute) ?>">
                                    <i class="bi <?= $isStudent ? 'bi-collection-play' : 'bi-grid-1x2' ?> me-1" aria-hidden="true"></i><?= $isStudent ? 'My learning' : 'Dashboard' ?>
                                </a>
                            </li>
                            <li class="nav-item">
                                <?= view('partials/logout_form', [
                                    'buttonClass' => 'btn btn-outline-secondary btn-sm px-3 py-2 d-inline-flex align-items-center gap-1',
                                    'label'       => 'Sign out',
                                ]) ?>
                            </li>
                        <?php elseif (! empty($studentLoginEnabled)): ?>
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
                <?php endif; ?>
            </div>
        </div>
    </nav>
</header>
<?php if ($stripFixed): ?>
    <div class="pankh-site-header-spacer" aria-hidden="true"></div>
<?php endif; ?>
