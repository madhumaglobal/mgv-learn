<?php
/**
 * Move up / move down buttons for an ordered curriculum item.
 *
 * @var string $action  POST URL accepting `direction` = up|down
 * @var bool   $isFirst
 * @var bool   $isLast
 * @var string $label   Item noun for screen readers, e.g. "section"
 */
?>
<form method="post" action="<?= esc($action, 'attr') ?>" class="btn-group btn-group-sm" role="group" aria-label="Reorder <?= esc($label, 'attr') ?>">
    <?= csrf_field() ?>
    <button type="submit" name="direction" value="up" class="btn btn-outline-secondary"<?= $isFirst ? ' disabled' : '' ?> title="Move up">
        <i class="bi bi-arrow-up" aria-hidden="true"></i><span class="visually-hidden">Move <?= esc($label) ?> up</span>
    </button>
    <button type="submit" name="direction" value="down" class="btn btn-outline-secondary"<?= $isLast ? ' disabled' : '' ?> title="Move down">
        <i class="bi bi-arrow-down" aria-hidden="true"></i><span class="visually-hidden">Move <?= esc($label) ?> down</span>
    </button>
</form>
