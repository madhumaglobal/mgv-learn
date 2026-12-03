<?php
/**
 * Profile photo preview, optional removal, and file input.
 *
 * @var array<string, mixed> $currentUser
 */
$displayName = (string) ($currentUser['name'] ?? '');
$maxKb       = \App\Libraries\UploadStorage::effectiveMaxKb(config(\Config\Uploads::class)->avatarMaxKb);
$hasPhoto    = avatar_url(isset($currentUser['avatar']) ? (string) $currentUser['avatar'] : null) !== null;
?>
<div class="mb-3">
    <label for="field-avatar" class="form-label fw-medium">Profile photo</label>
    <div class="d-flex align-items-center gap-3 mb-2">
        <?= view('partials/account_avatar', [
            'currentUser' => $currentUser,
            'displayName' => $displayName,
            'avatarClass' => 'mgv-avatar mgv-avatar--lg',
        ]) ?>
        <?php if ($hasPhoto): ?>
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="field-remove_avatar" name="remove_avatar" value="1">
                <label class="form-check-label small" for="field-remove_avatar">Remove current photo</label>
            </div>
        <?php endif; ?>
    </div>
    <input type="file" id="field-avatar" name="avatar" accept="image/png,image/jpeg,image/webp"
           class="form-control<?= invalid_class('avatar') ?>">
    <div class="form-text">JPG, PNG, or WebP up to <?= esc(\App\Libraries\UploadStorage::formatKb($maxKb)) ?>. The photo is cropped to a square.</div>
    <?= field_error('avatar') ?>
</div>
