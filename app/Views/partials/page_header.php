<?php
/**
 * Reusable page header partial for dashboard and inner views.
 *
 * @var string $pageTitle
 * @var string|null $pageSubtitle
 * @var string|null $actionsHtml Optional pre-rendered HTML for right-side actions
 */
?>
<div class="pankh-page-header">
    <div>
        <h1 class="pankh-page-header__title"><?= esc($pageTitle) ?></h1>
        <?php if (! empty($pageSubtitle)): ?>
            <p class="pankh-page-header__subtitle"><?= esc($pageSubtitle) ?></p>
        <?php endif; ?>
    </div>
    <?php if (! empty($actionsHtml)): ?>
        <div class="d-flex align-items-center gap-2">
            <?= $actionsHtml ?>
        </div>
    <?php endif; ?>
</div>
