<?php

/**
 * Boots CodeIgniter far enough to run migrations and seeders.
 * The normal console boot always builds a CLI request, which throws on a web install.
 */
final class PankhInstallBoot extends CodeIgniter\Boot
{
    public static function bootForInstall(Config\Paths $paths): void
    {
        static::definePathConstants($paths);
        static::loadConstants();
        static::checkMissingExtensions();
        static::loadDotEnv($paths);

        if (! defined('ENVIRONMENT')) {
            static::defineEnvironment();
        }

        static::loadEnvironmentBootstrap($paths);
        static::loadCommonFunctions();
        static::loadAutoloader();
        static::setExceptionHandler();
        static::initializeKint();
        static::autoloadHelpers();

        Config\Services::createRequest(new Config\App(), is_cli());
        service('routes')->loadRoutes();
    }
}
