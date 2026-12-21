<!doctype html>
<html lang="en">
<head>
    <?= $this->include('partials/head') ?>
</head>
<body class="d-flex flex-column min-vh-100">
    <?php service('installationReport')->report(); ?>
    <?= $this->include('partials/public_navbar') ?>

    <main class="flex-grow-1">
        <?php if (session()->getFlashdata('success') || session()->getFlashdata('error') || session()->getFlashdata('warning') || session()->getFlashdata('info')): ?>
            <div class="container pt-4">
                <?= $this->include('partials/flash_messages') ?>
            </div>
        <?php endif; ?>

        <?= $this->renderSection('content') ?>
    </main>

    <?php if ($showTestimonials ?? true): ?>
        <?= $this->include('partials/testimonials_section') ?>
    <?php endif; ?>
    <?= $this->include('partials/public_footer') ?>
    <?= $this->include('partials/scripts') ?>
</body>
</html>
