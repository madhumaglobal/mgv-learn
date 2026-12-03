<?php
/**
 * Dashboard metric card.
 *
 * @var string      $icon
 * @var string      $label
 * @var string      $value Pre-formatted display value (escaped here)
 * @var string|null $hint
 */
?>
<div class="pankh-card pankh-stat-card h-100">
    <div class="pankh-card__body d-flex align-items-start gap-3">
        <span class="pankh-stat-card__icon" aria-hidden="true"><i class="bi <?= esc($icon, 'attr') ?>"></i></span>
        <div class="min-w-0">
            <div class="pankh-stat-card__label"><?= esc($label) ?></div>
            <div class="pankh-stat-card__value"><?= esc($value) ?></div>
            <?php if (! empty($hint)): ?>
                <div class="small text-muted-ink"><?= esc($hint) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>
