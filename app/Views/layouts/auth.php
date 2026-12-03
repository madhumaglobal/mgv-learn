<!doctype html>
<html lang="en">
<head>
    <?= $this->include('partials/head') ?>
</head>
<body class="pankh-auth">
    <?= view('partials/public_top_strip', [], ['saveData' => false]) ?>
    <main class="pankh-auth__main">
        <div class="pankh-auth__container">
            <div class="text-center mb-4">
                <?= view('partials/brand_mark', ['brandHref' => url_to('web.home')]) ?>
            </div>

            <div class="pankh-card">
                <div class="pankh-card__body p-4 p-sm-5">
                    <?= $this->include('partials/flash_messages') ?>
                    <?= $this->renderSection('content') ?>
                </div>
            </div>

            <p class="text-center small text-muted-ink mt-4 mb-0">
                <a href="<?= url_to('web.home') ?>" class="link-secondary text-decoration-none">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to <?= esc($appName) ?>
                </a>
            </p>
        </div>
    </main>

    <?= $this->include('partials/scripts') ?>
</body>
</html>
