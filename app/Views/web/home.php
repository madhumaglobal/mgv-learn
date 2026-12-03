<?= $this->extend('layouts/public') ?>

<?= $this->section('content') ?>
<?php
/**
 * @var array<string, string|null> $home         Homepage settings from SettingsService::all()
 * @var string                     $heroTitle    Falls back to the tagline when empty
 * @var string                     $heroSubtitle
 * @var list<array<string, mixed>> $featured
 * @var list<array<string, mixed>> $recent       Recently published, excluding featured
 * @var array{courses: int, lessons: int} $stats
 * @var bool                       $catalogAvailable False when courses could not be loaded
 */
$h = static fn (string $key, string $fallback = ''): string => trim((string) ($home[$key] ?? $fallback));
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

$isStudent = ! empty($currentUser) && $currentUser['role'] === 'student';
$isAdmin   = ! empty($currentUser) && $currentUser['role'] === 'admin';
$title     = trim($heroTitle) !== '' ? $heroTitle : $appTagline;
$showcase  = $featured !== [] ? $featured[0] : ($recent[0] ?? null);

$heroEyebrow   = $h('home_hero_eyebrow');
$heroCtaLabel  = $h('home_hero_cta_label');
$heroCtaTarget = $resolveUrl($h('home_hero_cta_url'), url_to('web.courses'));
$trustItems = [];
for ($i = 1; $i <= \App\Services\SettingsService::HERO_TRUST_MAX; $i++) {
    $trustLabel = $h('home_hero_trust_' . $i);
    $trustValue = $h('home_hero_trust_' . $i . '_value');
    if ($trustLabel === '') {
        continue;
    }
    $trustItems[] = ['label' => $trustLabel, 'value' => $trustValue];
}
$trustNote = $h('home_hero_trust_note');

$heroPanelIcons = ['bi-collection-play', 'bi-graph-up-arrow', 'bi-arrow-repeat'];
$heroPanelItems = [];
for ($i = 1; $i <= 3; $i++) {
    $pTitle = $h('home_hero_panel_' . $i . '_title');
    $pText  = $h('home_hero_panel_' . $i . '_text');
    if ($pTitle !== '' || $pText !== '') {
        $heroPanelItems[] = ['icon' => $heroPanelIcons[$i - 1], 'title' => $pTitle, 'text' => $pText];
    }
}

$showHeroCourse = ($home['home_hero_show_course'] ?? '1') === '1';
$heroAside      = null;
if ($showHeroCourse) {
    if ($showcase !== null) {
        $heroAside = 'course';
    } elseif ($heroPanelItems !== []) {
        $heroAside = 'panel';
    }
}
$showStats = ($home['home_show_stats'] ?? '1') === '1';
$showWhy   = ($home['home_show_why'] ?? '1') === '1';
$showHow   = ($home['home_show_how'] ?? '1') === '1';
$showCta   = ($home['home_show_cta'] ?? '1') === '1';

$whyIcons = ['bi-collection-play', 'bi-unlock', 'bi-graph-up-arrow', 'bi-arrow-repeat'];
$whyCards = [];
for ($i = 1; $i <= 4; $i++) {
    $cTitle = $h('home_why_' . $i . '_title');
    $cText  = $h('home_why_' . $i . '_text');
    if ($cTitle !== '' || $cText !== '') {
        $whyCards[] = ['icon' => $whyIcons[$i - 1], 'title' => $cTitle, 'text' => $cText];
    }
}

$howSteps = [];
for ($i = 1; $i <= 3; $i++) {
    $sTitle = $h('home_how_' . $i . '_title');
    $sText  = $h('home_how_' . $i . '_text');
    if ($sTitle !== '' || $sText !== '') {
        $howSteps[] = ['title' => $sTitle, 'text' => $sText];
    }
}

$ctaPrimaryLabel   = $h('home_cta_button_label');
$ctaPrimaryTarget  = $resolveUrl($h('home_cta_button_url'), url_to('web.courses'));
$ctaSecondaryLabel = $h('home_cta_secondary_label');
$ctaSecondaryRaw   = $h('home_cta_secondary_url');
?>
<section class="pankh-hero<?= $heroAside === null ? ' pankh-hero--full' : '' ?>">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="<?= $heroAside === null ? 'col-12' : 'col-lg-6' ?>">
                <?php if ($heroEyebrow !== ''): ?>
                    <span class="pankh-eyebrow"><i class="bi bi-mortarboard" aria-hidden="true"></i><?= esc($heroEyebrow) ?></span>
                <?php endif; ?>
                <h1 class="pankh-hero__title mb-3"><?= esc($title) ?></h1>
                <?php if (trim($heroSubtitle) !== ''): ?>
                    <p class="lead text-secondary-ink mb-4 pankh-hero__lead"><?= esc($heroSubtitle) ?></p>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mb-4">
                    <?php if ($heroCtaLabel !== ''): ?>
                        <a href="<?= esc($heroCtaTarget['url'], 'attr') ?>" class="btn btn-primary btn-lg px-4"<?= $heroCtaTarget['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <i class="bi bi-grid me-2" aria-hidden="true"></i><?= esc($heroCtaLabel) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($isStudent): ?>
                        <a href="<?= url_to('student.courses') ?>" class="btn btn-outline-secondary btn-lg px-4">
                            <i class="bi bi-play-circle me-2" aria-hidden="true"></i>Continue learning
                        </a>
                    <?php elseif ($isAdmin): ?>
                        <a href="<?= url_to('admin.dashboard') ?>" class="btn btn-outline-secondary btn-lg px-4">
                            <i class="bi bi-grid-1x2 me-2" aria-hidden="true"></i>Admin dashboard
                        </a>
                    <?php elseif (! empty($registrationEnabled)): ?>
                        <a href="<?= url_to('web.register') ?>" class="btn btn-outline-secondary btn-lg px-4">
                            <i class="bi bi-person-plus me-2" aria-hidden="true"></i>Create a free account
                        </a>
                    <?php elseif (! empty($studentLoginEnabled)): ?>
                        <a href="<?= url_to('web.login') ?>" class="btn btn-outline-secondary btn-lg px-4">
                            <i class="bi bi-box-arrow-in-right me-2" aria-hidden="true"></i>Sign in
                        </a>
                    <?php endif; ?>
                </div>

                <?php if ($trustItems !== []): ?>
                    <div class="pankh-trust-stats">
                        <?php foreach ($trustItems as $trust): ?>
                            <?php
                            $countTo = null;
                            $suffix  = '';
                            if (preg_match('/^(\d[\d,]*)(.*)$/u', $trust['value'], $countMatch) === 1) {
                                $countTo = (int) str_replace(',', '', $countMatch[1]);
                                $suffix  = $countMatch[2];
                            }
                            ?>
                            <div class="pankh-trust-stat">
                                <?php if ($trust['value'] !== ''): ?>
                                    <div class="pankh-trust-stat__value"<?= $countTo !== null ? ' data-count="' . $countTo . '" data-suffix="' . esc($suffix, 'attr') . '"' : '' ?>>
                                        <?= $countTo !== null ? '0' . esc($suffix) : esc($trust['value']) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($trust['label'] !== ''): ?>
                                    <div class="pankh-trust-stat__label"><?= esc($trust['label']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($trustNote !== ''): ?>
                        <p class="pankh-trust-note mb-0"><?= esc($trustNote) ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if ($heroAside !== null): ?>
            <div class="col-lg-6">
                <?php if ($heroAside === 'course'): ?>
                    <div class="pankh-hero__showcase">
                        <?php if ($h('home_hero_showcase_label') !== ''): ?>
                            <div class="pankh-hero__showcase-label"><i class="bi bi-stars" aria-hidden="true"></i><?= esc($h('home_hero_showcase_label')) ?></div>
                        <?php endif; ?>
                        <?= view('partials/course_card', ['course' => $showcase]) ?>
                    </div>
                <?php else: ?>
                    <div class="pankh-card pankh-hero__panel p-4 p-lg-5">
                        <ul class="list-unstyled mb-0 d-flex flex-column gap-4">
                            <?php foreach ($heroPanelItems as $item): ?>
                                <li class="d-flex gap-3">
                                    <span class="pankh-feature-icon"><i class="bi <?= esc($item['icon'], 'attr') ?>" aria-hidden="true"></i></span>
                                    <div>
                                        <?php if ($item['title'] !== ''): ?><div class="fw-semibold"><?= esc($item['title']) ?></div><?php endif; ?>
                                        <?php if ($item['text'] !== ''): ?><div class="small text-secondary-ink"><?= esc($item['text']) ?></div><?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($showStats && $stats['courses'] > 0): ?>
    <section class="pankh-statbar" aria-label="Catalog at a glance">
        <div class="container">
            <ul class="pankh-statbar__list list-unstyled mb-0">
                <li><i class="bi bi-journal-bookmark" aria-hidden="true"></i><span><strong><?= esc(number_format($stats['courses'])) ?></strong> <?= $stats['courses'] === 1 ? 'course' : 'courses' ?></span></li>
                <?php if ($stats['lessons'] > 0): ?>
                    <li><i class="bi bi-collection-play" aria-hidden="true"></i><span><strong><?= esc(number_format($stats['lessons'])) ?></strong> <?= $stats['lessons'] === 1 ? 'lesson' : 'lessons' ?></span></li>
                <?php endif; ?>
                <?php if ($h('home_stat_3_text') !== ''): ?>
                    <li><i class="bi bi-unlock" aria-hidden="true"></i><span><?= esc($h('home_stat_3_text')) ?></span></li>
                <?php endif; ?>
                <?php if ($h('home_stat_4_text') !== ''): ?>
                    <li><i class="bi bi-phone" aria-hidden="true"></i><span><?= esc($h('home_stat_4_text')) ?></span></li>
                <?php endif; ?>
            </ul>
        </div>
    </section>
<?php endif; ?>

<?php if ($featured !== []): ?>
    <section class="pankh-section" aria-labelledby="featured-heading">
        <div class="container">
            <div class="pankh-section-heading">
                <div>
                    <?php if ($h('home_featured_eyebrow') !== ''): ?>
                        <span class="pankh-section-eyebrow"><?= esc($h('home_featured_eyebrow')) ?></span>
                    <?php endif; ?>
                    <h2 id="featured-heading"><?= esc($h('home_featured_title', 'Featured courses')) ?></h2>
                    <?php if ($h('home_featured_subtitle') !== ''): ?>
                        <p><?= esc($h('home_featured_subtitle')) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($h('home_featured_button') !== ''): ?>
                    <a href="<?= url_to('web.courses') ?>" class="btn btn-outline-secondary btn-sm px-3"><?= esc($h('home_featured_button')) ?> <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                <?php endif; ?>
            </div>
            <div class="row g-4">
                <?php foreach ($featured as $course): ?>
                    <div class="col-sm-6 col-lg-4"><?= view('partials/course_card', ['course' => $course]) ?></div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($recent !== []): ?>
    <section class="pankh-section<?= $featured !== [] ? ' pankh-band' : '' ?>" aria-labelledby="recent-heading">
        <div class="container">
            <div class="pankh-section-heading">
                <div>
                    <?php if ($h('home_recent_eyebrow') !== ''): ?>
                        <span class="pankh-section-eyebrow"><?= esc($h('home_recent_eyebrow')) ?></span>
                    <?php endif; ?>
                    <h2 id="recent-heading"><?= esc($h('home_recent_title', 'Recently published')) ?></h2>
                    <?php if ($h('home_recent_subtitle') !== ''): ?>
                        <p><?= esc($h('home_recent_subtitle')) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($featured === [] && $h('home_recent_button') !== ''): ?>
                    <a href="<?= url_to('web.courses') ?>" class="btn btn-outline-secondary btn-sm px-3"><?= esc($h('home_recent_button')) ?> <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                <?php endif; ?>
            </div>
            <div class="row g-4">
                <?php foreach ($recent as $course): ?>
                    <div class="col-sm-6 col-lg-4"><?= view('partials/course_card', ['course' => $course]) ?></div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($featured === [] && $recent === [] && (int) $stats['courses'] === 0): ?>
    <section class="pankh-section">
        <div class="container">
            <?= view('partials/empty_state', $catalogAvailable ? [
                'icon'  => 'bi-journal-bookmark',
                'title' => $h('home_empty_title', 'New courses are on the way'),
                'text'  => $h('home_empty_text', 'No courses have been published yet. Check back soon.'),
            ] : [
                'icon'  => 'bi-exclamation-circle',
                'title' => 'Courses are unavailable right now',
                'text'  => 'The course catalog could not be loaded. Please try again shortly.',
            ], ['saveData' => false]) ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($showWhy && ($h('home_why_title') !== '' || $whyCards !== [])): ?>
    <section class="pankh-section<?= ($featured !== [] && $recent === []) || ($featured === [] && $recent !== []) ? ' pankh-band' : '' ?>" aria-labelledby="why-heading">
        <div class="container">
            <div class="pankh-section-heading pankh-section-heading--center">
                <div>
                    <?php if ($h('home_why_eyebrow') !== ''): ?>
                        <span class="pankh-section-eyebrow"><?= esc($h('home_why_eyebrow')) ?></span>
                    <?php endif; ?>
                    <?php if ($h('home_why_title') !== ''): ?>
                        <h2 id="why-heading"><?= esc($h('home_why_title')) ?></h2>
                    <?php endif; ?>
                    <?php if ($h('home_why_subtitle') !== ''): ?>
                        <p><?= esc($h('home_why_subtitle')) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($whyCards !== []): ?>
                <div class="row g-4">
                    <?php foreach ($whyCards as $card): ?>
                        <div class="col-md-6 col-lg-3">
                            <div class="pankh-feature-card pankh-feature-card--center h-100">
                                <span class="pankh-feature-icon"><i class="bi <?= esc($card['icon'], 'attr') ?>" aria-hidden="true"></i></span>
                                <?php if ($card['title'] !== ''): ?><h3><?= esc($card['title']) ?></h3><?php endif; ?>
                                <?php if ($card['text'] !== ''): ?><p><?= esc($card['text']) ?></p><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($showHow && ($h('home_how_title') !== '' || $howSteps !== [])): ?>
    <section class="pankh-section" aria-labelledby="how-heading">
        <div class="container">
            <div class="pankh-section-heading pankh-section-heading--center">
                <div>
                    <?php if ($h('home_how_eyebrow') !== ''): ?>
                        <span class="pankh-section-eyebrow"><?= esc($h('home_how_eyebrow')) ?></span>
                    <?php endif; ?>
                    <?php if ($h('home_how_title') !== ''): ?>
                        <h2 id="how-heading"><?= esc($h('home_how_title')) ?></h2>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($howSteps !== []): ?>
                <ol class="pankh-steps-grid list-unstyled">
                    <?php foreach ($howSteps as $idx => $step): ?>
                        <li>
                            <span class="pankh-step-number"><?= $idx + 1 ?></span>
                            <?php if ($step['title'] !== ''): ?><h3><?= esc($step['title']) ?></h3><?php endif; ?>
                            <?php if ($step['text'] !== ''): ?><p><?= esc($step['text']) ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($showCta && ($h('home_cta_title') !== '' || $h('home_cta_text') !== '')): ?>
    <section class="pb-5">
        <div class="container">
            <div class="pankh-cta">
                <div>
                    <?php if ($h('home_cta_title') !== ''): ?>
                        <h2 class="h3 fw-bold mb-2"><?= esc($h('home_cta_title')) ?></h2>
                    <?php endif; ?>
                    <?php if ($h('home_cta_text') !== ''): ?>
                        <p class="mb-0 pankh-cta__text"><?= esc($h('home_cta_text')) ?></p>
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-wrap gap-2 align-self-center">
                    <?php if ($ctaPrimaryLabel !== ''): ?>
                        <a href="<?= esc($ctaPrimaryTarget['url'], 'attr') ?>" class="btn btn-light btn-lg px-4"<?= $ctaPrimaryTarget['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= esc($ctaPrimaryLabel) ?></a>
                    <?php endif; ?>
                    <?php if ($ctaSecondaryLabel !== '' && $ctaSecondaryRaw !== ''): ?>
                        <?php $ctaSecondaryTarget = $resolveUrl($ctaSecondaryRaw, url_to('web.contact')); ?>
                        <a href="<?= esc($ctaSecondaryTarget['url'], 'attr') ?>" class="btn btn-outline-light btn-lg px-4"<?= $ctaSecondaryTarget['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= esc($ctaSecondaryLabel) ?></a>
                    <?php elseif ($ctaSecondaryLabel !== '' && empty($currentUser) && ! empty($registrationEnabled)): ?>
                        <a href="<?= url_to('web.register') ?>" class="btn btn-outline-light btn-lg px-4"><?= esc($ctaSecondaryLabel) ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>
<?= $this->endSection() ?>
