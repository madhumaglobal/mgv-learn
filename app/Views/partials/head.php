<?php
/**
 * Shared <head> partial for all MGV Learn layouts.
 *
 * @var string $appName
 * @var string $appTagline
 * @var string|null $pageTitle
 */
$resolvedTitle = ! empty($pageTitle)
    ? esc($pageTitle) . ' — ' . esc($appName)
    : esc($appName) . ' — ' . esc($appTagline);
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="<?= esc(! empty($metaDescription) ? $metaDescription : $appName . ' — ' . $appTagline) ?>">
<title><?= $resolvedTitle ?></title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= base_url('assets/css/mgv.css') ?>?v=<?= (int) @filemtime(FCPATH . 'assets/css/mgv.css') ?>" rel="stylesheet">
<link rel="icon" type="image/png" href="<?= esc(! empty($siteFaviconUrl) ? $siteFaviconUrl : base_url('assets/brand/mg-favicon.png'), 'attr') ?>">
<?php
$customPrimary   = ! empty($brandColor) && $brandColor !== \App\Services\SettingsService::DEFAULT_BRAND_COLOR;
$customSecondary = ! empty($secondaryColor) && $secondaryColor !== \App\Services\SettingsService::DEFAULT_SECONDARY_COLOR;
?>
<?php if ($customPrimary || $customSecondary): ?>
<style><?= brand_palette_css(
    $customPrimary ? $brandColor : '',
    $customSecondary ? $secondaryColor : null
) ?></style>
<?php endif; ?>

<?= $this->renderSection('styles') ?>
