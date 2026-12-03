<?php
/**
 * Renders testimonial cards for the dedicated /testimonials page and its
 * infinite-scroll JSON feed. All images and video iframes are lazy-loaded.
 *
 * @var list<array<string, mixed>> $items
 */
foreach ($items as $item): ?>
    <div class="col">
        <article class="pankh-testimonial-card pankh-testimonial-card--vertical h-100 d-flex flex-column">
            <?= view('partials/testimonial_media', ['item' => $item], ['saveData' => false]) ?>
            <?= view('partials/testimonial_details', ['item' => $item, 'compact' => true, 'courseAsBadge' => true], ['saveData' => false]) ?>
        </article>
    </div>
<?php endforeach; ?>
