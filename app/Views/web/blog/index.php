<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var list<array<string, mixed>> $posts
 * @var \CodeIgniter\Pager\Pager    $pager
 */
?>
<section class="mgv-page-hero">
    <div class="container">
        <h1 class="h2 fw-bold mb-2">Blog</h1>
        <p class="text-secondary-ink mb-0">Articles and updates from <?= esc($appName) ?>.</p>
    </div>
</section>

<section class="py-4 py-lg-5">
    <div class="container">
        <?php if ($posts === []): ?>
            <div class="mgv-card">
                <div class="mgv-empty-state">
                    <div class="mgv-empty-state__icon" aria-hidden="true"><i class="bi bi-newspaper"></i></div>
                    <h2 class="mgv-empty-state__title">No articles yet</h2>
                    <p class="mgv-empty-state__text mb-0">New posts will appear here.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($posts as $post): ?>
                    <?php
                    $imageUrl = blog_image_url(isset($post['featured_image']) ? (string) $post['featured_image'] : null);
                    $url      = url_to('web.blog.show', $post['slug']);
                    ?>
                    <div class="col-sm-6 col-lg-4">
                        <article class="mgv-course-card h-100">
                            <a class="mgv-course-card__media" href="<?= esc($url, 'attr') ?>">
                                <?php if ($imageUrl !== null): ?>
                                    <img src="<?= esc($imageUrl, 'attr') ?>" alt="">
                                <?php else: ?>
                                    <span class="mgv-course-card__placeholder" aria-hidden="true"><i class="bi bi-newspaper"></i></span>
                                <?php endif; ?>
                            </a>
                            <div class="mgv-course-card__body">
                                <p class="small text-muted-ink mb-2"><?= esc(format_datetime((string) ($post['published_at'] ?? ''), 'M j, Y')) ?></p>
                                <h2 class="mgv-course-card__title h5">
                                    <a href="<?= esc($url, 'attr') ?>"><?= esc($post['title']) ?></a>
                                </h2>
                                <?php if (trim((string) ($post['excerpt'] ?? '')) !== ''): ?>
                                    <p class="mgv-course-card__summary mb-0"><?= esc($post['excerpt']) ?></p>
                                <?php endif; ?>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($pager->getPageCount() > 1): ?>
                <div class="mt-5 d-flex justify-content-center"><?= $pager->links('default', 'bootstrap') ?></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
<?= $this->endSection() ?>
