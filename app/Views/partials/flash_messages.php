<?php
/**
 * Reusable session flash message renderer.
 * Supports: success, error, warning, info.
 */
$session = session();
$alerts  = [
    'success' => ['class' => 'alert-success', 'icon' => 'bi-check-circle-fill'],
    'error'   => ['class' => 'alert-danger', 'icon' => 'bi-exclamation-triangle-fill'],
    'warning' => ['class' => 'alert-warning', 'icon' => 'bi-exclamation-circle-fill'],
    'info'    => ['class' => 'alert-info', 'icon' => 'bi-info-circle-fill'],
];
?>
<?php foreach ($alerts as $key => $config): ?>
    <?php $message = $session->getFlashdata($key); ?>
    <?php if (! empty($message)): ?>
        <div class="alert <?= esc($config['class']) ?> alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
            <i class="bi <?= esc($config['icon']) ?> flex-shrink-0" aria-hidden="true"></i>
            <div><?= esc((string) $message) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
<?php endforeach; ?>
