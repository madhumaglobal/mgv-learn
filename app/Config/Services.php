<?php

namespace Config;

use App\Libraries\Payments\PaymentManager;
use App\Libraries\RateLimiter;
use App\Libraries\UploadStorage;
use App\Services\AuthService;
use App\Models\ContactMessageModel;
use App\Services\ContactService;
use App\Services\CourseService;
use App\Services\CurriculumService;
use App\Services\EnrollmentService;
use App\Services\LearningService;
use App\Services\LoginThrottle;
use App\Services\MailService;
use App\Services\OrderService;
use App\Services\PasswordResetService;
use App\Services\ProductProClient;
use App\Services\ProductProLicense;
use App\Services\SettingsService;
use App\Services\SiteNavigation;
use App\Services\ReleaseUpdater;
use App\Services\InstallationReportService;
use App\Services\UpdateCheckService;
use App\Services\UpdateDownloadReportService;
use App\Services\VendorSupportAccount;
use App\Services\VendorSupportClient;
use App\Services\VendorSupportService;
use CodeIgniter\Config\BaseService;
use CodeIgniter\Config\Services as AppServices;
use CodeIgniter\View\View;
use Config\View as ViewConfig;

/**
 * Services Configuration file.
 *
 * Application-specific shared services for MGV Learn.
 */
class Services extends BaseService
{
    public static function auth(bool $getShared = true): AuthService
    {
        if ($getShared) {
            return static::getSharedInstance('auth');
        }

        return new AuthService();
    }

    public static function siteSettings(bool $getShared = true): SettingsService
    {
        if ($getShared) {
            return static::getSharedInstance('siteSettings');
        }

        return new SettingsService();
    }

    /**
     * Header menu and footer page links. Not shared by default: menu edits take effect immediately
     * and the lookups are only two small queries per public page.
     */
    public static function siteNavigation(bool $getShared = false): SiteNavigation
    {
        if ($getShared) {
            return static::getSharedInstance('siteNavigation');
        }

        return new SiteNavigation();
    }

    public static function rateLimiter(bool $getShared = true): RateLimiter
    {
        if ($getShared) {
            return static::getSharedInstance('rateLimiter');
        }

        return new RateLimiter(static::cache());
    }

    public static function loginThrottle(bool $getShared = true): LoginThrottle
    {
        if ($getShared) {
            return static::getSharedInstance('loginThrottle');
        }

        return new LoginThrottle(static::rateLimiter());
    }

    public static function passwordReset(bool $getShared = true): PasswordResetService
    {
        if ($getShared) {
            return static::getSharedInstance('passwordReset');
        }

        return new PasswordResetService();
    }

    public static function uploadStorage(bool $getShared = true): UploadStorage
    {
        if ($getShared) {
            return static::getSharedInstance('uploadStorage');
        }

        return new UploadStorage(config(Uploads::class));
    }

    public static function courseManager(bool $getShared = true): CourseService
    {
        if ($getShared) {
            return static::getSharedInstance('courseManager');
        }

        return new CourseService(static::uploadStorage());
    }

    public static function curriculum(bool $getShared = true): CurriculumService
    {
        if ($getShared) {
            return static::getSharedInstance('curriculum');
        }

        return new CurriculumService(static::uploadStorage());
    }

    public static function learning(bool $getShared = true): LearningService
    {
        if ($getShared) {
            return static::getSharedInstance('learning');
        }

        return new LearningService(static::curriculum());
    }

    public static function enrollments(bool $getShared = true): EnrollmentService
    {
        if ($getShared) {
            return static::getSharedInstance('enrollments');
        }

        return new EnrollmentService();
    }

    public static function payments(bool $getShared = true): PaymentManager
    {
        if ($getShared) {
            return static::getSharedInstance('payments');
        }

        $config = static::siteSettings()->applyPaymentSettings(config(Payments::class));

        return new PaymentManager($config);
    }

    public static function orders(bool $getShared = true): OrderService
    {
        if ($getShared) {
            return static::getSharedInstance('orders');
        }

        $config = static::siteSettings()->applyPaymentSettings(config(Payments::class));

        return new OrderService(static::payments(), static::enrollments(), $config);
    }

    /**
     * Outgoing email using .env settings or Admin → Email settings. Not shared, so saved
     * settings apply immediately.
     */
    public static function siteMail(bool $getShared = false): MailService
    {
        if ($getShared) {
            return static::getSharedInstance('siteMail');
        }

        return new MailService(static::siteSettings());
    }

    public static function contact(bool $getShared = false): ContactService
    {
        if ($getShared) {
            return static::getSharedInstance('contact');
        }

        return new ContactService(static::siteSettings(), static::siteMail(), model(ContactMessageModel::class));
    }

    /**
     * Compares the installed release with the latest Madhuma Global release. Shared so one
     * admin page view reuses the cached result for the rest of the request.
     */
    public static function updateCheck(bool $getShared = true): UpdateCheckService
    {
        if ($getShared) {
            return static::getSharedInstance('updateCheck');
        }

        return new UpdateCheckService();
    }

    /**
     * Reports this site to Madhuma Global so staff can see active installations.
     * Shared so layout and sidebar do not send two check-ins on one request.
     */
    public static function installationReport(bool $getShared = true): InstallationReportService
    {
        if ($getShared) {
            return static::getSharedInstance('installationReport');
        }

        return new InstallationReportService();
    }

    /**
     * Reports an update download to Madhuma Global. Failures are ignored so
     * the site update can continue when Madhuma Global is unreachable.
     */
    public static function updateDownloadReport(bool $getShared = true): UpdateDownloadReportService
    {
        if ($getShared) {
            return static::getSharedInstance('updateDownloadReport');
        }

        return new UpdateDownloadReportService();
    }

    /**
     * Installs a newer release for the current site. Shared so a page render and
     * the install action use one instance, including its crash recovery.
     */
    public static function releaseUpdater(bool $getShared = true): ReleaseUpdater
    {
        if ($getShared) {
            return static::getSharedInstance('releaseUpdater');
        }

        return new ReleaseUpdater();
    }

    public static function productProClient(bool $getShared = true): ProductProClient
    {
        if ($getShared) {
            return static::getSharedInstance('productProClient');
        }

        return new ProductProClient();
    }

    public static function productProLicense(bool $getShared = true): ProductProLicense
    {
        if ($getShared) {
            return static::getSharedInstance('productProLicense');
        }

        return new ProductProLicense();
    }

    public static function vendorSupport(bool $getShared = true): VendorSupportService
    {
        if ($getShared) {
            return static::getSharedInstance('vendorSupport');
        }

        return new VendorSupportService();
    }

    public static function vendorSupportClient(bool $getShared = true): VendorSupportClient
    {
        if ($getShared) {
            return static::getSharedInstance('vendorSupportClient');
        }

        return new VendorSupportClient();
    }

    public static function vendorSupportAccount(bool $getShared = true): VendorSupportAccount
    {
        if ($getShared) {
            return static::getSharedInstance('vendorSupportAccount');
        }

        return new VendorSupportAccount();
    }

    public static function renderer(?string $viewPath = null, ?ViewConfig $config = null, bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('renderer', $viewPath, $config);
        }

        $viewPath = in_array($viewPath, [null, '', '0'], true) ? (new Paths())->viewDirectory : $viewPath;
        $config ??= config(ViewConfig::class);

        return new View($config, $viewPath, AppServices::get('locator'), CI_DEBUG, AppServices::get('logger'));
    }
}
