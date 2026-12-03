<!doctype html>
<html lang="en">
<head>
    <?= $this->include('partials/head') ?>
</head>
<body>
    <div class="mgv-shell" x-data="mgvShell" @keydown.escape.window="closeSidebar()">
        <div class="mgv-sidebar-backdrop d-lg-none" x-show="sidebarOpen" x-cloak @click="closeSidebar()"></div>

        <?= $this->include('partials/admin_sidebar') ?>

        <div class="mgv-main">
            <?= $this->include('partials/app_topbar') ?>

            <?php
            service('releaseUpdater')->recoverIfNeeded();
            $installedVersion = (string) ($appVersion ?? config(\Config\MGV::class)->version);
            $availableUpdate  = service('updateCheck')->availableUpdate();
            ?>
            <main class="mgv-content">
                <?php if ($availableUpdate !== null): ?>
                    <div class="mgv-update-banner" role="status">
                        <div class="mgv-update-banner__copy">
                            <span class="mgv-update-banner__mark" aria-hidden="true"><i class="bi bi-exclamation-triangle"></i></span>
                            <div>
                                <p class="mgv-update-banner__title">MGV Learn <?= esc($availableUpdate['version']) ?> is ready to install</p>
                                <p class="mgv-update-banner__meta">This site is currently on version <?= esc($installedVersion) ?>.</p>
                            </div>
                        </div>
                        <a class="btn btn-sm btn-warning" href="<?= url_to('admin.updates') ?>">Review update</a>
                    </div>
                <?php endif; ?>
                <?= $this->include('partials/flash_messages') ?>
                <?= $this->renderSection('content') ?>
            </main>

            <footer class="mgv-main-footer">
                <div>
                    Build with <a href="https://madhumaglobal.com" target="_blank" rel="noopener noreferrer"><?= esc(config(\Config\MGV::class)->appName) ?></a>
                </div>
                <div class="mgv-main-footer__version">
                    Version <?= esc($installedVersion) ?>
                    <?php if ($availableUpdate !== null): ?>
                        <a class="mgv-main-footer__update" href="<?= url_to('admin.updates') ?>">Update to <?= esc($availableUpdate['version']) ?></a>
                    <?php endif; ?>
                </div>
            </footer>
        </div>
    </div>

    <?= $this->include('partials/scripts') ?>
</body>
</html>
