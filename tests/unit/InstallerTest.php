<?php

use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class InstallerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/install/Installer.php';
    }

    public function testNeedsInstallOnlyWhenEnvAndLockAreMissing(): void
    {
        $root = sys_get_temp_dir() . '/pankh-install-' . bin2hex(random_bytes(4));
        mkdir($root . '/writable', 0777, true);
        file_put_contents($root . '/.env', "CI_ENVIRONMENT = development\n");

        $this->assertFalse(PankhInstaller::needsInstall($root));

        unlink($root . '/.env');
        $this->assertTrue(PankhInstaller::needsInstall($root));

        file_put_contents($root . '/writable/installed.lock', "installed_at=test\n");
        $this->assertFalse(PankhInstaller::needsInstall($root));

        unlink($root . '/writable/installed.lock');
        rmdir($root . '/writable');
        rmdir($root);
    }

    public function testEnvFileQuotesSecretsAndOmitsTheAdminPassword(): void
    {
        $env = PankhInstaller::renderEnv([
            'db_host'     => 'localhost',
            'db_port'     => '3306',
            'db_name'     => 'pankh_lms',
            'db_user'     => 'pankh',
            'db_pass'     => 'p@ss "word"',
            'site_name'   => 'Pankh LMS',
            'site_url'    => 'https://courses.example.com/',
            'admin_email' => 'admin@example.com',
        ], 'hex2bin:0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');

        $this->assertStringContainsString('CI_ENVIRONMENT = production', $env);
        $this->assertStringContainsString('app.forceGlobalSecureRequests = true', $env);
        $this->assertStringContainsString('cookie.secure = true', $env);
        $this->assertStringContainsString('database.default.password = "p@ss \\"word\\""', $env);
        $this->assertStringNotContainsString('PANKH_ADMIN_PASSWORD', $env);
        $this->assertStringNotContainsString('PANKH_SEED_DEMO', $env);
    }

    public function testHttpSiteDoesNotForceSecureCookies(): void
    {
        $env = PankhInstaller::renderEnv([
            'db_host'     => 'localhost',
            'db_port'     => '3306',
            'db_name'     => 'pankh_lms',
            'db_user'     => 'pankh',
            'db_pass'     => '',
            'site_name'   => 'Pankh LMS',
            'site_url'    => 'http://localhost/',
            'admin_email' => 'admin@example.com',
        ], 'hex2bin:aa');

        $this->assertStringContainsString('app.forceGlobalSecureRequests = false', $env);
        $this->assertStringContainsString('cookie.secure = false', $env);
        $this->assertStringContainsString("database.default.password = ''", $env);
    }

    public function testValidationRejectsAShortAdminPasswordWithoutConnecting(): void
    {
        $errors = PankhInstaller::validate([
            'db_host'                 => 'localhost',
            'db_port'                 => '3306',
            'db_name'                 => 'pankh_lms',
            'db_user'                 => 'root',
            'db_pass'                 => '',
            'site_name'               => 'Pankh LMS',
            'site_url'                => 'http://localhost/',
            'admin_name'              => 'Amit',
            'admin_email'             => 'admin@example.com',
            'admin_password'          => 'short',
            'admin_password_confirm'  => 'short',
            'skip_connection_check'   => '1',
        ]);

        $this->assertArrayHasKey('admin_password', $errors);
    }
}
