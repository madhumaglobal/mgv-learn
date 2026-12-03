<?php
/**
 * Announcement strip above the public menu.
 *
 * @var string|null $topStripText
 * @var bool|null   $topStripFixed
 */
$text = trim((string) ($topStripText ?? ''));

if ($text === '') {
    return;
}

$fixed = ! empty($topStripFixed);
?>
<div class="pankh-top-strip<?= $fixed ? ' pankh-top-strip--fixed' : '' ?>" role="region" aria-label="Announcement">
    <div class="container pankh-top-strip__inner"><?= top_strip_html($text) ?></div>
</div>
