<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed> $page Published row from the pages table
 */
?>
<section class="mgv-page-hero">
    <div class="container">
        <h1 class="h2 fw-bold mb-0"><?= esc($page['title']) ?></h1>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row">
            <div class="col-lg-8">
                <div class="mgv-prose mgv-prose--lg"><?= format_page_content($page['content'] ?? '') ?></div>
            </div>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
