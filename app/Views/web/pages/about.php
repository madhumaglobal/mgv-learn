<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, string|null>        $about
 * @var string                            $aboutContent Plain text from Admin → Pages → About
 * @var array{courses: int, lessons: int} $stats
 */
$a = static fn (string $key, string $fallback = ''): string => trim((string) ($about[$key] ?? $fallback));
$resolveUrl = static function (string $raw, string $fallback): array {
    $safe = \App\Services\SiteNavigation::safeUrl($raw);

    if ($safe === null) {
        return ['url' => $fallback, 'external' => false];
    }

    if (str_starts_with($safe, '/')) {
        return ['url' => site_url(ltrim($safe, '/')), 'external' => false];
    }

    return ['url' => $safe, 'external' => true];
};

$heroEyebrow     = $a('about_hero_eyebrow');
$heroTitle       = $a('about_hero_title') !== '' ? $a('about_hero_title') : 'About ' . $appName;
$heroSubtitle    = $a('about_hero_subtitle') !== '' ? $a('about_hero_subtitle') : (string) $appTagline;
$storyTitle      = $a('about_story_title');
$primaryLabel    = $a('about_primary_cta_label');
$primaryTarget   = $resolveUrl($a('about_primary_cta_url'), url_to('web.courses'));
$secondaryLabel  = $a('about_secondary_cta_label');
$secondaryTarget = $resolveUrl($a('about_secondary_cta_url'), url_to('web.contact'));

$showSidebar = ($about['about_show_sidebar'] ?? '1') === '1';
$showStats   = ($about['about_show_stats'] ?? '1') === '1';
$showMission = ($about['about_show_mission'] ?? '1') === '1';
$showValues  = ($about['about_show_values'] ?? '1') === '1';
$showCta     = ($about['about_show_cta'] ?? '1') === '1';

$highlightIcons = ['bi-unlock', 'bi-check2-circle', 'bi-arrow-repeat'];
$highlights     = [];
for ($i = 1; $i <= 3; $i++) {
    $hTitle = $a('about_highlight_' . $i . '_title');
    $hText  = $a('about_highlight_' . $i . '_text');
    if ($hTitle !== '' || $hText !== '') {
        $highlights[] = ['icon' => $highlightIcons[$i - 1], 'title' => $hTitle, 'text' => $hText];
    }
}

$valueIcons = ['bi-lightbulb', 'bi-rocket-takeoff', 'bi-clock-history', 'bi-shield-check'];
$values     = [];
for ($i = 1; $i <= 4; $i++) {
    $vTitle = $a('about_value_' . $i . '_title');
    $vText  = $a('about_value_' . $i . '_text');
    if ($vTitle !== '' || $vText !== '') {
        $values[] = ['icon' => $valueIcons[$i - 1], 'title' => $vTitle, 'text' => $vText];
    }
}

$missionTitle = $a('about_mission_card_title');
$missionText  = $a('about_mission_card_text');
$visionTitle  = $a('about_vision_card_title');
$visionText   = $a('about_vision_card_text');
$hasMissionCards = ($missionTitle !== '' || $missionText !== '' || $visionTitle !== '' || $visionText !== '');

$ctaPrimaryLabel    = $a('about_cta_button_label');
$ctaPrimaryTarget   = $resolveUrl($a('about_cta_button_url'), url_to('web.courses'));
$ctaSecondaryLabel  = $a('about_cta_secondary_label');
$ctaSecondaryTarget = $resolveUrl($a('about_cta_secondary_url'), url_to('web.contact'));
?>
<section class="pankh-page-hero">
    <div class="container">
        <?php if ($heroEyebrow !== ''): ?>
            <span class="pankh-eyebrow mb-3"><i class="bi bi-stars" aria-hidden="true"></i><?= esc($heroEyebrow) ?></span>
        <?php endif; ?>
        <h1 class="h2 fw-bold mb-2"><?= esc($heroTitle) ?></h1>
        <?php if ($heroSubtitle !== ''): ?>
            <p class="lead text-secondary-ink mb-0" style="max-width: 680px;"><?= esc($heroSubtitle) ?></p>
        <?php endif; ?>
    </div>
</section>

<!-- Story & Highlights -->
<?php
$hasImage        = ! empty($storyImageUrl);
$inlineSidebar   = ! $hasImage && $showSidebar;
$separateSidebar = $hasImage && $showSidebar;
?>
<section class="pankh-section">
    <div class="container">
        <div class="row g-4 g-lg-5 <?= $hasImage ? 'align-items-center' : 'align-items-start' ?>">
            <div class="<?= $hasImage ? 'col-lg-6' : ($inlineSidebar ? 'col-lg-7' : 'col-lg-9') ?>">
                <?php if ($storyTitle !== ''): ?>
                    <h2 class="h4 fw-bold mb-3"><?= esc($storyTitle) ?></h2>
                <?php endif; ?>
                <?php if (trim($aboutContent) !== ''): ?>
                    <div class="pankh-prose pankh-prose--lg"><?= format_paragraphs($aboutContent) ?></div>
                <?php endif; ?>

                <?php if ($primaryLabel !== '' || $secondaryLabel !== ''): ?>
                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <?php if ($primaryLabel !== ''): ?>
                            <a href="<?= esc($primaryTarget['url'], 'attr') ?>" class="btn btn-primary"<?= $primaryTarget['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= esc($primaryLabel) ?></a>
                        <?php endif; ?>
                        <?php if ($secondaryLabel !== ''): ?>
                            <a href="<?= esc($secondaryTarget['url'], 'attr') ?>" class="btn btn-outline-secondary"<?= $secondaryTarget['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= esc($secondaryLabel) ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($hasImage): ?>
                <div class="col-lg-6">
                    <div class="pankh-card overflow-hidden">
                        <img src="<?= esc($storyImageUrl, 'attr') ?>" alt="<?= esc($storyTitle !== '' ? $storyTitle : $heroTitle, 'attr') ?>" class="pankh-about-story-img">
                    </div>
                </div>
            <?php elseif ($inlineSidebar): ?>
                <div class="col-lg-5">
                    <div class="pankh-card">
                        <div class="pankh-card__body p-4">
                            <?php if ($a('about_sidebar_title') !== ''): ?>
                                <h2 class="h6 fw-bold mb-3"><?= esc($a('about_sidebar_title')) ?></h2>
                            <?php endif; ?>
                            <?php if ($highlights !== []): ?>
                                <ul class="list-unstyled mb-0 d-flex flex-column gap-3">
                                    <?php foreach ($highlights as $item): ?>
                                        <li class="d-flex gap-3">
                                            <span class="pankh-feature-icon"><i class="bi <?= esc($item['icon'], 'attr') ?>" aria-hidden="true"></i></span>
                                            <div>
                                                <?php if ($item['title'] !== ''): ?><div class="fw-semibold"><?= esc($item['title']) ?></div><?php endif; ?>
                                                <?php if ($item['text'] !== ''): ?><div class="small text-secondary-ink"><?= esc($item['text']) ?></div><?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if ($showStats && $stats['courses'] > 0): ?>
                                <hr>
                                <div class="d-flex gap-4">
                                    <div><div class="h4 fw-bold mb-0"><?= esc(number_format($stats['courses'])) ?></div><div class="small text-muted-ink"><?= $stats['courses'] === 1 ? 'Course' : 'Courses' ?></div></div>
                                    <?php if ($stats['lessons'] > 0): ?>
                                        <div><div class="h4 fw-bold mb-0"><?= esc(number_format($stats['lessons'])) ?></div><div class="small text-muted-ink"><?= $stats['lessons'] === 1 ? 'Lesson' : 'Lessons' ?></div></div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($separateSidebar && ($highlights !== [] || ($showStats && $stats['courses'] > 0))): ?>
            <div class="pankh-card mt-5">
                <div class="pankh-card__body p-4 p-lg-5">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                        <?php if ($a('about_sidebar_title') !== ''): ?>
                            <h2 class="h5 fw-bold mb-0"><?= esc($a('about_sidebar_title')) ?></h2>
                        <?php endif; ?>
                        <?php if ($showStats && $stats['courses'] > 0): ?>
                            <div class="d-flex gap-4">
                                <div class="d-flex align-items-baseline gap-2">
                                    <span class="h5 fw-bold mb-0 text-primary"><?= esc(number_format($stats['courses'])) ?></span>
                                    <span class="small text-muted-ink"><?= $stats['courses'] === 1 ? 'Course' : 'Courses' ?></span>
                                </div>
                                <?php if ($stats['lessons'] > 0): ?>
                                    <div class="d-flex align-items-baseline gap-2">
                                        <span class="h5 fw-bold mb-0 text-primary"><?= esc(number_format($stats['lessons'])) ?></span>
                                        <span class="small text-muted-ink"><?= $stats['lessons'] === 1 ? 'Lesson' : 'Lessons' ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($highlights !== []): ?>
                        <div class="row g-4">
                            <?php foreach ($highlights as $item): ?>
                                <div class="col-md-4">
                                    <div class="d-flex gap-3">
                                        <span class="pankh-feature-icon"><i class="bi <?= esc($item['icon'], 'attr') ?>" aria-hidden="true"></i></span>
                                        <div>
                                            <?php if ($item['title'] !== ''): ?><div class="fw-semibold mb-1"><?= esc($item['title']) ?></div><?php endif; ?>
                                            <?php if ($item['text'] !== ''): ?><div class="small text-secondary-ink"><?= esc($item['text']) ?></div><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Mission & Vision -->
<?php if ($showMission && ($a('about_mission_title') !== '' || $hasMissionCards)): ?>
    <section class="pankh-section pankh-band" aria-labelledby="about-mission-heading">
        <div class="container">
            <div class="pankh-section-heading pankh-section-heading--center">
                <div>
                    <?php if ($a('about_mission_eyebrow') !== ''): ?>
                        <span class="pankh-section-eyebrow"><?= esc($a('about_mission_eyebrow')) ?></span>
                    <?php endif; ?>
                    <?php if ($a('about_mission_title') !== ''): ?>
                        <h2 id="about-mission-heading"><?= esc($a('about_mission_title')) ?></h2>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($hasMissionCards): ?>
                <div class="row g-4">
                    <?php if ($missionTitle !== '' || $missionText !== ''): ?>
                        <div class="col-md-6">
                            <div class="pankh-card h-100">
                                <div class="pankh-card__body p-4 p-lg-5">
                                    <span class="pankh-feature-icon mb-3"><i class="bi bi-bullseye" aria-hidden="true"></i></span>
                                    <?php if ($missionTitle !== ''): ?><h3 class="h5 fw-bold mb-2"><?= esc($missionTitle) ?></h3><?php endif; ?>
                                    <?php if ($missionText !== ''): ?><p class="text-secondary-ink mb-0"><?= esc($missionText) ?></p><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($visionTitle !== '' || $visionText !== ''): ?>
                        <div class="col-md-6">
                            <div class="pankh-card h-100">
                                <div class="pankh-card__body p-4 p-lg-5">
                                    <span class="pankh-feature-icon mb-3"><i class="bi bi-compass" aria-hidden="true"></i></span>
                                    <?php if ($visionTitle !== ''): ?><h3 class="h5 fw-bold mb-2"><?= esc($visionTitle) ?></h3><?php endif; ?>
                                    <?php if ($visionText !== ''): ?><p class="text-secondary-ink mb-0"><?= esc($visionText) ?></p><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<!-- Core Principles / Values -->
<?php if ($showValues && ($a('about_values_title') !== '' || $values !== [])): ?>
    <section class="pankh-section" aria-labelledby="about-values-heading">
        <div class="container">
            <div class="pankh-section-heading pankh-section-heading--center">
                <div>
                    <?php if ($a('about_values_eyebrow') !== ''): ?>
                        <span class="pankh-section-eyebrow"><?= esc($a('about_values_eyebrow')) ?></span>
                    <?php endif; ?>
                    <?php if ($a('about_values_title') !== ''): ?>
                        <h2 id="about-values-heading"><?= esc($a('about_values_title')) ?></h2>
                    <?php endif; ?>
                    <?php if ($a('about_values_subtitle') !== ''): ?>
                        <p><?= esc($a('about_values_subtitle')) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($values !== []): ?>
                <div class="row g-4">
                    <?php foreach ($values as $val): ?>
                        <div class="col-md-6 col-lg-3">
                            <div class="pankh-feature-card pankh-feature-card--center h-100">
                                <span class="pankh-feature-icon"><i class="bi <?= esc($val['icon'], 'attr') ?>" aria-hidden="true"></i></span>
                                <?php if ($val['title'] !== ''): ?><h3><?= esc($val['title']) ?></h3><?php endif; ?>
                                <?php if ($val['text'] !== ''): ?><p><?= esc($val['text']) ?></p><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<!-- Bottom CTA Banner -->
<?php if ($showCta && ($a('about_cta_title') !== '' || $a('about_cta_text') !== '')): ?>
    <section class="pb-5">
        <div class="container">
            <div class="pankh-cta">
                <div>
                    <?php if ($a('about_cta_title') !== ''): ?>
                        <h2 class="h3 fw-bold mb-2"><?= esc($a('about_cta_title')) ?></h2>
                    <?php endif; ?>
                    <?php if ($a('about_cta_text') !== ''): ?>
                        <p class="mb-0 pankh-cta__text"><?= esc($a('about_cta_text')) ?></p>
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-wrap gap-2 align-self-center">
                    <?php if ($ctaPrimaryLabel !== ''): ?>
                        <a href="<?= esc($ctaPrimaryTarget['url'], 'attr') ?>" class="btn btn-light btn-lg px-4"<?= $ctaPrimaryTarget['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= esc($ctaPrimaryLabel) ?></a>
                    <?php endif; ?>
                    <?php if ($ctaSecondaryLabel !== ''): ?>
                        <a href="<?= esc($ctaSecondaryTarget['url'], 'attr') ?>" class="btn btn-outline-light btn-lg px-4"<?= $ctaSecondaryTarget['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= esc($ctaSecondaryLabel) ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>
<?= $this->endSection() ?>
