<?php
/**
 * Public website footer.
 *
 * @var string                    $appName
 * @var string                    $appTagline
 * @var array<string, mixed>|null $currentUser
 * @var bool|null                 $studentLoginEnabled
 * @var bool|null                 $registrationEnabled
 * @var string|null               $contactPhone
 * @var string|null               $footerSupportEmail
 * @var string|null               $whatsappUrl
 * @var string|null               $footerText
 * @var list<array{key: string, label: string, icon: string, url: string}>|null $socialLinks
 */
$footerPages = \Config\Services::siteNavigation(false)->footerPages();
$showAccount = ! empty($currentUser) || ! empty($studentLoginEnabled);
$productName = config(\Config\MGV::class)->appName;
$productUrl  = service('vendorSupport')->vendor()['productUrl'];
?>
<footer class="mgv-public-footer mt-auto">
    <div class="mgv-public-footer__main">
        <div class="container">
            <div class="row g-4 g-lg-5">
                <!-- Brand & Social -->
                <div class="col-12 col-lg-4">
                    <?= view('partials/brand_mark', ['brandHref' => url_to('web.home'), 'brandInverse' => true]) ?>
                    <?php if (! empty($appTagline)): ?>
                        <p class="mgv-public-footer__tagline mt-3 mb-0"><?= esc($appTagline) ?></p>
                    <?php endif; ?>

                    <?php if (! empty($socialLinks)): ?>
                        <ul class="mgv-social list-unstyled d-flex flex-wrap gap-2 mt-4 mb-0" aria-label="Follow us on social media">
                            <?php foreach ($socialLinks as $social): ?>
                                <li>
                                    <a href="<?= esc($social['url'], 'attr') ?>" class="mgv-social__link mgv-social__link--<?= esc($social['key'], 'attr') ?>"
                                       target="_blank" rel="noopener noreferrer"
                                       aria-label="<?= esc($social['label'], 'attr') ?>" title="<?= esc($social['label'], 'attr') ?>">
                                        <i class="bi <?= esc($social['icon'], 'attr') ?>" aria-hidden="true"></i>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- Explore -->
                <div class="col-6 col-md-4 col-lg-2 <?= ($showAccount || $footerPages !== []) ? '' : 'offset-lg-2' ?>">
                    <h2 class="mgv-footer-heading">Explore</h2>
                    <ul class="mgv-footer-links list-unstyled mb-0">
                        <li><a href="<?= url_to('web.home') ?>">Home</a></li>
                        <li><a href="<?= url_to('web.courses') ?>">All courses</a></li>
                        <li><a href="<?= url_to('web.testimonials') ?>">Testimonials</a></li>
                        <li><a href="<?= url_to('web.blog') ?>">Blog</a></li>
                        <li><a href="<?= url_to('web.about') ?>">About</a></li>
                        <li><a href="<?= url_to('web.contact') ?>">Contact</a></li>
                    </ul>
                </div>

                <?php if ($footerPages !== []): ?>
                    <!-- Custom Pages -->
                    <div class="col-6 col-md-4 col-lg-2">
                        <h2 class="mgv-footer-heading">Resources</h2>
                        <ul class="mgv-footer-links list-unstyled mb-0">
                            <?php foreach ($footerPages as $footerPage): ?>
                                <li><a href="<?= esc($footerPage['url'], 'attr') ?>"><?= esc($footerPage['title']) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($showAccount): ?>
                    <!-- Account -->
                    <div class="col-6 col-md-4 col-lg-2">
                        <h2 class="mgv-footer-heading">Account</h2>
                        <ul class="mgv-footer-links list-unstyled mb-0">
                            <?php if (! empty($currentUser)): ?>
                                <?php if ($currentUser['role'] === 'student'): ?>
                                    <li><a href="<?= url_to('student.dashboard') ?>">Dashboard</a></li>
                                    <li><a href="<?= url_to('student.courses') ?>">My courses</a></li>
                                    <li><a href="<?= url_to('student.profile') ?>">Profile</a></li>
                                <?php else: ?>
                                    <li><a href="<?= url_to('admin.dashboard') ?>">Admin dashboard</a></li>
                                <?php endif; ?>
                            <?php else: ?>
                                <li><a href="<?= url_to('web.login') ?>">Sign in</a></li>
                                <?php if (! empty($registrationEnabled)): ?>
                                    <li><a href="<?= url_to('web.register') ?>">Create account</a></li>
                                <?php endif; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Support -->
                <div class="col-12 col-md-6 <?= ($showAccount && $footerPages !== []) ? 'col-lg-2' : 'col-lg-3 ms-lg-auto' ?>">
                    <h2 class="mgv-footer-heading">Support</h2>
                    <ul class="mgv-footer-contact list-unstyled mb-0">
                        <?php if (! empty($footerSupportEmail)): ?>
                            <li>
                                <i class="bi bi-envelope" aria-hidden="true"></i>
                                <a href="mailto:<?= esc($footerSupportEmail, 'attr') ?>" class="text-break"><?= esc($footerSupportEmail) ?></a>
                            </li>
                        <?php endif; ?>
                        <?php if (! empty($contactPhone)): ?>
                            <li>
                                <i class="bi bi-telephone" aria-hidden="true"></i>
                                <a href="tel:<?= esc(preg_replace('/[^0-9+]/', '', $contactPhone) ?? '', 'attr') ?>"><?= esc($contactPhone) ?></a>
                            </li>
                        <?php endif; ?>
                        <?php if (! empty($whatsappUrl)): ?>
                            <li>
                                <i class="bi bi-whatsapp" aria-hidden="true"></i>
                                <a href="<?= esc($whatsappUrl, 'attr') ?>" target="_blank" rel="noopener noreferrer">WhatsApp chat</a>
                            </li>
                        <?php endif; ?>
                        <li>
                            <i class="bi bi-chat-dots" aria-hidden="true"></i>
                            <a href="<?= url_to('web.contact') ?>">Send us a message</a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="mgv-public-footer__bottom">
        <div class="container py-3 small d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
            <div>
                <?php if (! empty($footerText)): ?>
                    <?= esc($footerText) ?>
                <?php else: ?>
                    &copy; <?= esc(date('Y')) ?> <?= esc($appName) ?>. All rights reserved.
                <?php endif; ?>
            </div>
            <div class="mgv-public-footer__credit">
                Build with <a href="<?= esc($productUrl, 'attr') ?>" target="_blank" rel="noopener noreferrer"><?= esc($productName) ?></a>
            </div>
        </div>
    </div>

    <?php if (! empty($whatsappUrl)): ?>
        <a href="<?= esc($whatsappUrl, 'attr') ?>" class="mgv-whatsapp-fab" target="_blank" rel="noopener noreferrer"
           aria-label="Chat with us on WhatsApp" title="Chat with us on WhatsApp">
            <i class="bi bi-whatsapp" aria-hidden="true"></i>
        </a>
    <?php endif; ?>
</footer>
