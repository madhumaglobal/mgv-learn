<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, mixed> $post
 * @var string|null          $imageUrl
 */
?>
<section class="mgv-page-hero">
    <div class="container">
        <p class="mb-2"><a href="<?= url_to('web.blog') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Blog</a></p>
        <h1 class="h2 fw-bold mb-2"><?= esc($post['title']) ?></h1>
        <p class="text-secondary-ink mb-0"><?= esc(format_datetime((string) ($post['published_at'] ?? ''), 'F j, Y')) ?></p>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row">
            <div class="col-lg-8">
                <?php if ($imageUrl !== null): ?>
                    <img class="mgv-blog-cover" src="<?= esc($imageUrl, 'attr') ?>" alt="">
                <?php endif; ?>
                <?php if (trim((string) ($post['excerpt'] ?? '')) !== ''): ?>
                    <p class="lead text-secondary-ink"><?= esc($post['excerpt']) ?></p>
                <?php endif; ?>
                <div class="mgv-prose mgv-prose--lg"><?= format_page_content($post['content'] ?? '') ?></div>
            </div>
        </div>
    </div>
</section>
<?= $this->endSection() ?>
