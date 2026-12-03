<?php
/**
 * Public Testimonials section rendered before the footer on all public pages.
 *
 * - Vertical (9:16) video testimonials and image testimonials render in a
 *   vertical 4–5 column responsive grid with full, uncropped images.
 * - Horizontal (16:9) video testimonials render in a widescreen 3-column grid.
 */
use App\Models\TestimonialModel;

$hasMore  = false;
$nextPage = 2;

try {
    $pageResult   = model(TestimonialModel::class)->publishedPage(1, TestimonialModel::HOME_SECTION_PAGE);
    $testimonials = $pageResult['items'];
    $hasMore      = $pageResult['hasMore'];
} catch (\Throwable) {
    $testimonials = [];
}

if ($testimonials === []) {
    return;
}

$groups           = TestimonialModel::partitionSection($testimonials);
$verticalItems    = $groups['vertical'];
$horizontalVideos = $groups['horizontal'];

$settingsService = service('siteSettings');
$loadMode        = $settingsService->testimonialsLoadMode();
$sectionEyebrow  = trim((string) $settingsService->get('testimonials_eyebrow', 'Learner stories'));
$sectionHeading  = trim((string) $settingsService->get('testimonials_heading', 'What our learners say'));
$sectionSubtitle = trim((string) $settingsService->get('testimonials_subtitle', 'Real feedback and outcomes from people learning with us.'));
?>
<section class="pankh-testimonials-section py-5 border-top" aria-labelledby="pankh-testimonials-heading"
         data-load-mode="<?= esc($loadMode, 'attr') ?>"
         data-feed-url="<?= esc(url_to('web.testimonials.home_feed'), 'attr') ?>"
         data-next-page="<?= (int) $nextPage ?>"
         data-has-more="<?= $hasMore ? '1' : '0' ?>">
    <div class="container">
        <div class="text-center mx-auto mb-5" style="max-width: 40rem;">
            <?php if ($sectionEyebrow !== ''): ?>
                <span class="pankh-kicker"><?= esc($sectionEyebrow) ?></span>
            <?php endif; ?>
            <?php if ($sectionHeading !== ''): ?>
                <h2 id="pankh-testimonials-heading" class="h2 mt-2 mb-2"><?= esc($sectionHeading) ?></h2>
            <?php endif; ?>
            <?php if ($sectionSubtitle !== ''): ?>
                <p class="text-body-secondary mb-0"><?= esc($sectionSubtitle) ?></p>
            <?php endif; ?>
        </div>

        <div id="pankh-testimonials-vertical" class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-3 justify-content-center<?= $horizontalVideos !== [] ? ' mb-5' : '' ?><?= $verticalItems === [] ? ' d-none' : '' ?>">
            <?= view('partials/testimonial_section_cards', ['items' => $verticalItems, 'variant' => 'vertical'], ['saveData' => false]) ?>
        </div>

        <div id="pankh-testimonials-horizontal" class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 justify-content-center<?= $horizontalVideos === [] ? ' d-none' : '' ?>">
            <?= view('partials/testimonial_section_cards', ['items' => $horizontalVideos, 'variant' => 'horizontal'], ['saveData' => false]) ?>
        </div>

        <div class="text-center mt-4">
            <?php if ($hasMore && $loadMode === 'scroll'): ?>
                <div id="pankh-testimonials-loader" class="d-none py-2 text-body-secondary small" role="status" aria-live="polite">
                    <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading more testimonials…
                </div>
                <div id="pankh-testimonials-sentinel" style="height: 1px;" aria-hidden="true"></div>
            <?php endif; ?>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <?php if ($hasMore && $loadMode === 'button'): ?>
                    <button type="button" id="pankh-testimonials-load-more" class="btn btn-outline-primary btn-sm px-3">
                        Load more
                    </button>
                <?php endif; ?>
                <a href="<?= esc(url_to('web.testimonials'), 'attr') ?>" class="btn btn-outline-primary btn-sm px-3">
                    View all testimonials <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                </a>
            </div>
        </div>
        <?php if ($hasMore): ?>
            <script>
            (function () {
                var section = document.querySelector('.pankh-testimonials-section');
                var vertical = document.getElementById('pankh-testimonials-vertical');
                var horizontal = document.getElementById('pankh-testimonials-horizontal');
                var button = document.getElementById('pankh-testimonials-load-more');
                var loader = document.getElementById('pankh-testimonials-loader');
                var sentinel = document.getElementById('pankh-testimonials-sentinel');
                if (!section) {
                    return;
                }

                var mode = section.getAttribute('data-load-mode') === 'scroll' ? 'scroll' : 'button';
                var nextPage = parseInt(section.getAttribute('data-next-page') || '2', 10);
                var hasMore = section.getAttribute('data-has-more') === '1';
                var loading = false;
                var observer = null;

                function append(container, html) {
                    if (!container || !html) {
                        return;
                    }
                    container.classList.remove('d-none');
                    var tmp = document.createElement('div');
                    tmp.innerHTML = html;
                    while (tmp.firstElementChild) {
                        container.appendChild(tmp.firstElementChild);
                    }
                }

                function finish() {
                    hasMore = false;
                    if (button) button.remove();
                    if (loader) loader.classList.add('d-none');
                    if (observer && sentinel) observer.unobserve(sentinel);
                }

                function loadNext() {
                    if (!hasMore || loading) {
                        return;
                    }
                    loading = true;
                    if (button) {
                        button.disabled = true;
                        button.textContent = 'Loading…';
                    }
                    if (loader) loader.classList.remove('d-none');

                    fetch(section.getAttribute('data-feed-url') + '?page=' + encodeURIComponent(nextPage), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    })
                    .then(function (res) {
                        if (!res.ok) throw new Error('HTTP ' + res.status);
                        return res.json();
                    })
                    .then(function (data) {
                        append(vertical, data && data.verticalHtml);
                        append(horizontal, data && data.horizontalHtml);
                        if (vertical && horizontal && !horizontal.classList.contains('d-none')) {
                            vertical.classList.add('mb-5');
                        }
                        if (data && data.hasMore) {
                            nextPage = data.nextPage || (nextPage + 1);
                            if (button) {
                                button.disabled = false;
                                button.textContent = 'Load more';
                            }
                        } else {
                            finish();
                        }
                    })
                    .catch(function () {
                        if (button) {
                            button.disabled = false;
                            button.textContent = 'Load more';
                        }
                    })
                    .finally(function () {
                        loading = false;
                        if (loader) loader.classList.add('d-none');
                    });
                }

                if (mode === 'scroll' && sentinel && 'IntersectionObserver' in window) {
                    observer = new IntersectionObserver(function (entries) {
                        entries.forEach(function (entry) {
                            if (entry.isIntersecting) loadNext();
                        });
                    }, { rootMargin: '300px 0px' });
                    observer.observe(sentinel);
                } else if (button) {
                    button.addEventListener('click', loadNext);
                }
            })();
            </script>
        <?php endif; ?>
    </div>
</section>
