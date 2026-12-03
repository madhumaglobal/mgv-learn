<?php
/**
 * Testimonial cards for the before-footer section and the homepage Load more feed.
 *
 * @var list<array<string, mixed>> $items
 * @var string                     $variant vertical|horizontal
 */
$vertical = ($variant ?? 'vertical') === 'vertical';

foreach ($items as $item): ?>
    <div class="col">
        <article class="pankh-testimonial-card<?= $vertical ? ' pankh-testimonial-card--vertical' : '' ?> h-100 d-flex flex-column">
            <?= view('partials/testimonial_media', ['item' => $item], ['saveData' => false]) ?>
            <?= view('partials/testimonial_details', [
                'item'          => $item,
                'compact'       => $vertical,
                'courseAsBadge' => ! $vertical,
            ], ['saveData' => false]) ?>
        </article>
    </div>
<?php endforeach; ?>
