<?php
/**
 * Reusable password input with an Alpine.js show/hide toggle.
 *
 * @var string      $name
 * @var string      $label
 * @var string      $autocomplete
 * @var string|null $help
 */
$inputId = 'field-' . $name;
?>
<div class="mb-3" x-data="{ show: false }">
    <label for="<?= esc($inputId, 'attr') ?>" class="form-label fw-medium"><?= esc($label) ?></label>
    <div class="input-group has-validation">
        <input
            :type="show ? 'text' : 'password'"
            type="password"
            id="<?= esc($inputId, 'attr') ?>"
            name="<?= esc($name, 'attr') ?>"
            class="form-control<?= invalid_class($name) ?>"
            autocomplete="<?= esc($autocomplete, 'attr') ?>"
            required
        >
        <button type="button" class="btn btn-outline-secondary" @click="show = !show" :aria-label="show ? 'Hide password' : 'Show password'" aria-label="Show password">
            <i class="bi" :class="show ? 'bi-eye-slash' : 'bi-eye'" aria-hidden="true"></i>
        </button>
        <?= field_error($name) ?>
    </div>
    <?php if (! empty($help)): ?>
        <div class="form-text"><?= esc($help) ?></div>
    <?php endif; ?>
</div>
