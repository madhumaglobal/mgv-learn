<?php
/**
 * Circular account mark: the stored photo, or the first letter of the name.
 *
 * @var array<string, mixed> $currentUser
 * @var string               $displayName
 * @var string|null          $avatarClass
 */
$avatarClass = $avatarClass ?? 'mgv-avatar';
$initial     = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1)) : '?';
$avatarUrl   = avatar_url(isset($currentUser['avatar']) ? (string) $currentUser['avatar'] : null);
?>
<?php if ($avatarUrl !== null): ?>
    <img class="<?= esc($avatarClass, 'attr') ?>" src="<?= esc($avatarUrl, 'attr') ?>" alt="" width="36" height="36">
<?php else: ?>
    <span class="<?= esc($avatarClass, 'attr') ?>" aria-hidden="true"><?= esc($initial) ?></span>
<?php endif ?>
