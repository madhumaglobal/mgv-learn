<?php
/**
 * @var array{servicesUrl: string} $vendor
 * @var list<array{slug: string, name: string, summary: string, action: string, href: string, icon: string}> $plans
 * @var list<array{slug: string, name: string, summary: string, url: string, icon: string}> $services
 * @var bool $isPro
 * @var bool $signedIn
 */
$requestHref = static function (string $slug) use ($signedIn): string {
    if (! $signedIn) {
        return url_to('admin.support') . '#connect-account';
    }

    return url_to('admin.support.new') . '?service=' . rawurlencode($slug);
};
?>
<section class="mgv-card mb-4">
    <div class="mgv-card__header">
        <h2 class="h6 fw-semibold mb-0">MGV Learn plans</h2>
    </div>
    <div class="mgv-card__body">
        <div class="mgv-support-services">
            <?php foreach ($plans as $plan): ?>
                <?php
                $href = $plan['slug'] === 'upgrade-pro'
                    ? $plan['href']
                    : $requestHref($plan['slug']);
                $external = $plan['slug'] === 'upgrade-pro';
                $planClass = match ($plan['slug']) {
                    'upgrade-pro'   => ' mgv-support-service--upgrade',
                    'managed-setup' => ' mgv-support-service--setup',
                    'custom-quote'  => ' mgv-support-service--quote',
                    default         => '',
                };
                ?>
                <?php if ($plan['slug'] === 'upgrade-pro' && $isPro): ?>
                    <div class="mgv-support-service<?= $planClass ?>">
                        <span class="mgv-support-service__icon" aria-hidden="true"><i class="bi <?= esc($plan['icon']) ?>"></i></span>
                        <span class="mgv-support-service__body">
                            <strong><?= esc($plan['name']) ?></strong>
                            <span>Pro is already active on this site.</span>
                        </span>
                        <a class="mgv-support-service__action" href="<?= url_to('admin.license') ?>">View license</a>
                    </div>
                <?php else: ?>
                    <a class="mgv-support-service<?= $planClass ?>" href="<?= esc($href, 'attr') ?>"<?= $external ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                        <span class="mgv-support-service__icon" aria-hidden="true"><i class="bi <?= esc($plan['icon']) ?>"></i></span>
                        <span class="mgv-support-service__body">
                            <strong><?= esc($plan['name']) ?></strong>
                            <span><?= esc($plan['summary']) ?></span>
                        </span>
                        <span class="mgv-support-service__action"><?= esc($plan['action']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="mgv-card mb-4" id="service-requests">
    <div class="mgv-card__header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-semibold mb-0">Different service requests</h2>
        <a class="small text-decoration-none" href="<?= esc($vendor['servicesUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">View on website</a>
    </div>
    <div class="mgv-card__body">
        <p class="text-muted-ink mb-3">Choose a service to start a ticket. Madhuma Global will reply on that ticket.</p>
        <div class="mgv-support-services">
            <?php foreach ($services as $item): ?>
                <?php if (in_array($item['slug'], ['managed-setup', 'custom-quote'], true)): ?>
                    <?php continue; ?>
                <?php endif; ?>
                <a class="mgv-support-service" href="<?= esc($requestHref($item['slug']), 'attr') ?>">
                    <span class="mgv-support-service__icon" aria-hidden="true"><i class="bi <?= esc($item['icon']) ?>"></i></span>
                    <span class="mgv-support-service__body">
                        <strong><?= esc($item['name']) ?></strong>
                        <span><?= esc($item['summary']) ?></span>
                    </span>
                    <span class="mgv-support-service__action">Request</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
