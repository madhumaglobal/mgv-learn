<?php
/**
 * Public catalog course card.
 *
 * @var array<string, mixed> $course          Row from CourseModel::catalog()
 * @var string               $defaultCurrency
 */
$thumb      = course_thumbnail_url($course['thumbnail'] ?? null);
$url        = url_to('web.courses.show', $course['slug']);
$lessons    = (int) ($course['lesson_count'] ?? 0);
$duration   = format_duration($course['total_duration'] ?? 0);
$isExternal = ($course['access_type'] ?? '') === 'external';
$priceLabel = course_price_label($course, $defaultCurrency);
?>
<article class="pankh-course-card h-100">
    <a href="<?= esc($url, 'attr') ?>" class="pankh-course-card__media" tabindex="-1" aria-hidden="true">
        <?php if ($thumb !== null): ?>
            <img src="<?= esc($thumb, 'attr') ?>" alt="" loading="lazy">
        <?php else: ?>
            <span class="pankh-course-card__placeholder"><i class="bi bi-journal-bookmark"></i></span>
        <?php endif; ?>
        <?php if ($course['access_type'] === 'free'): ?>
            <span class="pankh-course-card__tag">Free</span>
        <?php elseif ($isExternal): ?>
            <span class="pankh-course-card__tag"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>External</span>
        <?php endif; ?>
    </a>
    <div class="pankh-course-card__body">
        <h3 class="pankh-course-card__title">
            <a href="<?= esc($url, 'attr') ?>" class="stretched-link"><?= esc($course['title']) ?></a>
        </h3>
        <?php if (! empty($course['short_description'])): ?>
            <p class="pankh-course-card__summary"><?= esc($course['short_description']) ?></p>
        <?php endif; ?>
        <div class="pankh-course-card__footer">
            <span class="small text-muted-ink">
                <?php if ($isExternal && $lessons === 0): ?>
                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>External course
                <?php else: ?>
                    <i class="bi bi-collection-play me-1" aria-hidden="true"></i><?= esc(count_label($lessons, 'lesson')) ?>
                    <?php if ($duration !== ''): ?>
                        <span class="mx-1" aria-hidden="true">&middot;</span><?= esc($duration) ?>
                    <?php endif; ?>
                <?php endif; ?>
            </span>
            <span class="pankh-price">
                <?php if ($priceLabel !== ''): ?>
                    <?php if (course_on_sale($course)): ?>
                        <span class="pankh-price__was"><?= esc(format_money($course['price'], $defaultCurrency)) ?></span>
                    <?php endif; ?>
                    <?= esc($priceLabel) ?>
                <?php else: ?>
                    View details
                <?php endif; ?>
            </span>
        </div>
    </div>
</article>
