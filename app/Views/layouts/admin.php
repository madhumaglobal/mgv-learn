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

            <main class="mgv-content">
                <?= $this->include('partials/flash_messages') ?>
                <?= $this->renderSection('content') ?>
            </main>

            <footer class="mgv-main-footer">
                <div>
                    Build with <a href="https://madhumaglobal.com" target="_blank" rel="noopener noreferrer"><?= esc(config(\Config\MGV::class)->appName) ?></a>
                </div>
                <div class="mgv-main-footer__version">Version <?= esc($appVersion ?? config(\Config\MGV::class)->version) ?></div>
            </footer>
        </div>
    </div>

    <?= $this->include('partials/scripts') ?>
</body>
</html>
