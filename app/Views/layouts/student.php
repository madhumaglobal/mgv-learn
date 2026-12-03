<!doctype html>
<html lang="en">
<head>
    <?= $this->include('partials/head') ?>
</head>
<body>
    <div class="pankh-shell" x-data="pankhShell" @keydown.escape.window="closeSidebar()">
        <div class="pankh-sidebar-backdrop d-lg-none" x-show="sidebarOpen" x-cloak @click="closeSidebar()"></div>

        <?= $this->include('partials/student_sidebar') ?>

        <div class="pankh-main">
            <?= $this->include('partials/app_topbar') ?>

            <main class="pankh-content">
                <?= $this->include('partials/flash_messages') ?>
                <?= $this->renderSection('content') ?>
            </main>
        </div>
    </div>

    <?= $this->include('partials/scripts') ?>
</body>
</html>
