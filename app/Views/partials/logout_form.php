<?php
/**
 * POST logout form styled by the caller (CSRF-protected).
 *
 * @var string      $buttonClass
 * @var string|null $label
 */
$label = $label ?? 'Logout';
?>
<form method="post" action="<?= url_to('web.logout') ?>" class="m-0">
    <?= csrf_field() ?>
    <button type="submit" class="<?= esc($buttonClass, 'attr') ?>">
        <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
        <span><?= esc($label) ?></span>
    </button>
</form>
