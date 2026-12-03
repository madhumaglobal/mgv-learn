<?php
/**
 * Dedicated public Testimonials page (/testimonials) with lazy-loaded media
 * and infinite scroll.
 *
 * @var string                     $eyebrow
 * @var string                     $heading
 * @var string                     $subtitle
 * @var list<array<string, mixed>> $items
 * @var int                        $total
 * @var bool                       $hasMore
 * @var int                        $nextPage
 * @var string                     $mediaFilter all|image|video
 * @var string                     $loadMode    button|scroll
 */
$loadMode = ($loadMode ?? 'button') === 'scroll' ? 'scroll' : 'button';
$feedUrl = url_to('web.testimonials.feed');
$filters = [
    'all'   => 'All',
    'video' => 'Videos',
    'image' => 'Images',
];
?>
<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<section class="pankh-page-hero border-bottom">
    <div class="container py-5">
        <div class="text-center mx-auto" style="max-width: 44rem;">
            <?php if ($eyebrow !== ''): ?>
                <span class="pankh-kicker"><?= esc($eyebrow) ?></span>
            <?php endif; ?>
            <h1 class="display-6 fw-bold mt-2 mb-3"><?= esc($heading) ?></h1>
            <?php if ($subtitle !== ''): ?>
                <p class="lead text-body-secondary mb-4"><?= esc($subtitle) ?></p>
            <?php endif; ?>

            <div class="d-inline-flex flex-wrap justify-content-center gap-2" role="navigation" aria-label="Filter testimonials">
                <?php foreach ($filters as $key => $label): ?>
                    <?php
                    $url      = $key === 'all' ? url_to('web.testimonials') : url_to('web.testimonials') . '?type=' . $key;
                    $isActive = $mediaFilter === $key;
                    ?>
                    <a href="<?= esc($url, 'attr') ?>"
                       class="btn btn-sm <?= $isActive ? 'btn-primary' : 'btn-outline-secondary' ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <?= esc($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <?php if ($items === []): ?>
            <div class="pankh-card">
                <div class="pankh-empty-state">
                    <div class="pankh-empty-state__icon" aria-hidden="true">
                        <i class="bi bi-chat-quote"></i>
                    </div>
                    <h2 class="pankh-empty-state__title">No testimonials yet</h2>
                    <p class="pankh-empty-state__text mb-0">
                        <?= $mediaFilter === 'all' ? 'Learner stories will appear here soon.' : 'No testimonials found for this filter.' ?>
                    </p>
                </div>
            </div>
        <?php else: ?>
            <div id="testimonials-grid"
                 class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-3"
                 data-feed-url="<?= esc($feedUrl, 'attr') ?>"
                 data-filter="<?= esc($mediaFilter, 'attr') ?>"
                 data-next-page="<?= (int) $nextPage ?>"
                 data-has-more="<?= $hasMore ? '1' : '0' ?>"
                 data-load-mode="<?= esc($loadMode, 'attr') ?>">
                <?= view('web/testimonials/_cards', ['items' => $items], ['saveData' => false]) ?>
            </div>

            <div id="testimonials-scroll-footer" class="text-center mt-5">
                <div id="testimonials-loader" class="d-none py-3 text-body-secondary small" role="status" aria-live="polite">
                    <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                    Loading more testimonials…
                </div>

                <?php if ($hasMore && $loadMode === 'button'): ?>
                    <button type="button" id="testimonials-load-more" class="btn btn-outline-primary">
                        Load more testimonials
                    </button>
                <?php endif; ?>

                <?php if ($hasMore && $loadMode === 'scroll'): ?>
                    <div id="testimonials-sentinel" style="height: 1px;" aria-hidden="true"></div>
                <?php endif; ?>

                <p id="testimonials-end" class="small text-body-secondary mb-0 <?= $hasMore ? 'd-none' : '' ?>">
                    You’ve reached the end of our learner stories.
                </p>
            </div>
        <?php endif; ?>
    </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var grid     = document.getElementById('testimonials-grid');
    var sentinel = document.getElementById('testimonials-sentinel');
    var loader   = document.getElementById('testimonials-loader');
    var loadBtn  = document.getElementById('testimonials-load-more');
    var endEl    = document.getElementById('testimonials-end');

    if (!grid) {
        return;
    }

    var feedUrl  = grid.getAttribute('data-feed-url');
    var filter   = grid.getAttribute('data-filter') || 'all';
    var nextPage = parseInt(grid.getAttribute('data-next-page') || '2', 10);
    var hasMore  = grid.getAttribute('data-has-more') === '1';
    var mode     = grid.getAttribute('data-load-mode') === 'scroll' ? 'scroll' : 'button';
    var loading  = false;
    var observer = null;

    function finish() {
        hasMore = false;
        grid.setAttribute('data-has-more', '0');
        if (loadBtn) loadBtn.classList.add('d-none');
        if (loader) loader.classList.add('d-none');
        if (endEl) endEl.classList.remove('d-none');
        if (observer && sentinel) observer.unobserve(sentinel);
    }

    function loadNext() {
        if (!hasMore || loading) {
            return;
        }

        loading = true;
        if (loader) loader.classList.remove('d-none');
        if (loadBtn) loadBtn.disabled = true;

        var url = feedUrl + '?page=' + encodeURIComponent(nextPage);
        if (filter !== 'all') {
            url += '&type=' + encodeURIComponent(filter);
        }

        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
        .then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function (data) {
            if (data && data.html) {
                var tmp = document.createElement('div');
                tmp.innerHTML = data.html;
                while (tmp.firstElementChild) {
                    grid.appendChild(tmp.firstElementChild);
                }
            }

            if (data && data.hasMore) {
                nextPage = data.nextPage || (nextPage + 1);
                grid.setAttribute('data-next-page', String(nextPage));
            } else {
                finish();
            }
        })
        .catch(function () {
            if (loadBtn) {
                loadBtn.classList.remove('d-none');
            }
        })
        .finally(function () {
            loading = false;
            if (loader) loader.classList.add('d-none');
            if (loadBtn) loadBtn.disabled = false;
        });
    }

    if (loadBtn) {
        loadBtn.addEventListener('click', loadNext);
    }

    if (mode === 'scroll' && hasMore && sentinel && 'IntersectionObserver' in window) {
        observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    loadNext();
                }
            });
        }, { rootMargin: '300px 0px' });

        observer.observe(sentinel);
    }
});
</script>
<?= $this->endSection() ?>
