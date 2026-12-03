<?php
/**
 * Reusable empty-state component.
 *
 * @var string      $icon        Bootstrap Icons class (e.g. 'bi-journal-bookmark')
 * @var string      $title       Short heading
 * @var string      $text        Supporting explanation
 * @var string|null $actionUrl   Optional call-to-action link
 * @var string|null $actionLabel
 */
?>
<div class="mgv-card">
    <div class="mgv-empty-state">
        <div class="mgv-empty-state__icon" aria-hidden="true">
            <i class="bi <?= esc($icon ?? 'bi-layers') ?>"></i>
        </div>
        <h2 class="mgv-empty-state__title"><?= esc($title) ?></h2>
        <p class="mgv-empty-state__text"><?= esc($text) ?></p>
        <?php if (! empty($actionUrl) && ! empty($actionLabel)): ?>
            <a href="<?= esc($actionUrl, 'attr') ?>" class="btn btn-primary mt-3"><?= esc($actionLabel) ?></a>
        <?php endif; ?>
    </div>
</div>
