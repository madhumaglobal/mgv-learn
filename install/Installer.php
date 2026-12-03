<?php

/**
 * First-run installer for Pankh LMS.
 *
 * Loaded before CodeIgniter boots. A fresh copy has no `.env` file, so the
 * first visit shows this setup wizard. After it finishes, `.env` and
 * writable/installed.lock exist and the normal application handles requests.
 */
final class PankhInstaller
{
    private const MIN_PHP = '8.2.0';

    /** @var list<string> */
    private const EXTENSIONS = ['intl', 'mbstring', 'mysqli', 'json', 'curl', 'openssl', 'gd', 'fileinfo'];

    public static function needsInstall(string $root): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);

        if (is_file($root . DIRECTORY_SEPARATOR . 'writable' . DIRECTORY_SEPARATOR . 'installed.lock')) {
            return false;
        }

        return ! is_file($root . DIRECTORY_SEPARATOR . '.env');
    }

    public static function serve(string $root): void
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('pankh_install');
            session_start();
        }

        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');

        $requirements = self::requirements($root);
        $errors       = [];
        $old          = [];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $token = (string) ($_POST['install_token'] ?? '');

            if ($token === '' || ! hash_equals((string) ($_SESSION['install_token'] ?? ''), $token)) {
                $errors['form'] = 'The setup form expired. Please submit it again.';
            } elseif (self::failedRequirements($requirements) !== []) {
                $errors['form'] = 'Fix the server requirements below before installing.';
            } else {
                $old = self::submitted();
                $errors = self::validate($old);

                if ($errors === []) {
                    try {
                        $result = self::install($root, $old);
                        self::render($root, $requirements, [], $old, $result);

                        return;
                    } catch (Throwable $e) {
                        $errors['form'] = $e->getMessage();
                    }
                }
            }
        }

        self::render($root, $requirements, $errors, $old, null);
    }

    /**
     * @param array<string, string> $input
     *
     * @return array{site_name: string, admin_email: string, demo_email: string, demo_password: string}
     */
    public static function install(string $root, array $input): array
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);

        if (! self::needsInstall($root)) {
            throw new RuntimeException('Pankh LMS is already installed.');
        }

        $input = self::normalize($input);
        $errors = self::validate($input);

        if ($errors !== []) {
            throw new RuntimeException((string) reset($errors));
        }

        self::assertDatabaseIsEmpty($input);

        $encryptionKey = 'hex2bin:' . bin2hex(random_bytes(32));
        self::exportInstallEnvironment($input, $encryptionKey);

        if (! defined('FCPATH')) {
            define('FCPATH', $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);
        }

        if (! defined('ENVIRONMENT')) {
            define('ENVIRONMENT', 'production');
        }

        require $root . '/app/Config/Paths.php';
        $paths = new Config\Paths();
        require $paths->systemDirectory . '/Boot.php';
        require __DIR__ . '/InstallBoot.php';
        PankhInstallBoot::bootForInstall($paths);

        $buffer = ob_get_level();
        ob_start();

        try {
            $migrations = Config\Services::migrations();

            if ($migrations->latest() === false) {
                throw new RuntimeException('Database migrations could not be completed.');
            }

            Config\Database::seeder()->call(App\Database\Seeds\DatabaseSeeder::class);

            $siteName = $input['site_name'];
            model(App\Models\SettingModel::class)->setValue('site_name', $siteName);

            if ($input['admin_email'] !== '') {
                model(App\Models\SettingModel::class)->setValue('support_email', $input['admin_email']);
            }
        } catch (Throwable $e) {
            while (ob_get_level() > $buffer) {
                ob_end_clean();
            }

            throw $e;
        } finally {
            while (ob_get_level() > $buffer) {
                ob_end_clean();
            }

            self::forgetSecretEnvironment();
        }

        $env = self::renderEnv($input, $encryptionKey);

        if (file_put_contents($root . DIRECTORY_SEPARATOR . '.env', $env, LOCK_EX) === false) {
            throw new RuntimeException('The database was created, but .env could not be written. Make the site folder writable by PHP and run setup again with an empty database.');
        }

        @chmod($root . DIRECTORY_SEPARATOR . '.env', 0640);

        $lock = $root . DIRECTORY_SEPARATOR . 'writable' . DIRECTORY_SEPARATOR . 'installed.lock';
        file_put_contents($lock, 'installed_at=' . gmdate('c') . "\n", LOCK_EX);

        return [
            'site_name'     => $input['site_name'],
            'admin_email'   => $input['admin_email'],
            'demo_email'    => App\Database\Seeds\SampleDataSeeder::DEMO_STUDENT_EMAIL,
            'demo_password' => App\Database\Seeds\SampleDataSeeder::DEMO_STUDENT_PASSWORD,
        ];
    }

    /**
     * @return list<array{label: string, ok: bool, detail: string}>
     */
    public static function requirements(string $root): array
    {
        $root  = rtrim($root, DIRECTORY_SEPARATOR);
        $items = [[
            'label'  => 'PHP ' . self::MIN_PHP . ' or newer',
            'ok'     => version_compare(PHP_VERSION, self::MIN_PHP, '>='),
            'detail' => 'Current version: ' . PHP_VERSION,
        ]];

        foreach (self::EXTENSIONS as $extension) {
            $items[] = [
                'label'  => 'PHP extension: ' . $extension,
                'ok'     => extension_loaded($extension),
                'detail' => extension_loaded($extension) ? 'Loaded' : 'Missing',
            ];
        }

        $writable = [
            $root                                  => 'Site folder (so setup can write .env)',
            $root . '/writable'                    => 'writable/',
            $root . '/writable/cache'              => 'writable/cache/',
            $root . '/writable/logs'               => 'writable/logs/',
            $root . '/writable/session'            => 'writable/session/',
            $root . '/writable/uploads'            => 'writable/uploads/',
        ];

        foreach ($writable as $path => $label) {
            $items[] = [
                'label'  => $label . ' is writable',
                'ok'     => is_dir($path) && is_writable($path),
                'detail' => is_dir($path) ? $path : 'Missing directory',
            ];
        }

        return $items;
    }

    /**
     * @param array<string, string> $input
     * @return array<string, string>
     */
    public static function validate(array $input): array
    {
        $input  = self::normalize($input);
        $errors = [];

        if (preg_match('/^[A-Za-z0-9.-]{1,253}$/', $input['db_host']) !== 1) {
            $errors['db_host'] = 'Enter a valid database host.';
        }

        $port = (int) $input['db_port'];

        if ($port < 1 || $port > 65535) {
            $errors['db_port'] = 'Enter a database port from 1 to 65535.';
        }

        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $input['db_name']) !== 1) {
            $errors['db_name'] = 'Use an existing database name with letters, numbers, dashes, or underscores.';
        }

        if ($input['db_user'] === '' || strlen($input['db_user']) > 80 || preg_match('/[\r\n]/', $input['db_user']) === 1) {
            $errors['db_user'] = 'Enter the database username.';
        }

        if (strlen($input['db_pass']) > 200 || preg_match('/[\r\n]/', $input['db_pass']) === 1) {
            $errors['db_pass'] = 'The database password cannot contain line breaks.';
        }

        if (strlen($input['site_name']) < 2 || strlen($input['site_name']) > 80) {
            $errors['site_name'] = 'Enter a site name between 2 and 80 characters.';
        }

        if (filter_var($input['site_url'], FILTER_VALIDATE_URL) === false || ! preg_match('#\Ahttps?://#i', $input['site_url'])) {
            $errors['site_url'] = 'Enter the full site URL, including http:// or https://.';
        }

        if (strlen($input['admin_name']) < 2 || strlen($input['admin_name']) > 150) {
            $errors['admin_name'] = 'Enter the administrator name.';
        }

        if (filter_var($input['admin_email'], FILTER_VALIDATE_EMAIL) === false || strlen($input['admin_email']) > 191) {
            $errors['admin_email'] = 'Enter a valid administrator email address.';
        }

        if (strlen($input['admin_password']) < 12 || preg_match('/^(?=.*[A-Za-z])(?=.*\d).+$/', $input['admin_password']) !== 1) {
            $errors['admin_password'] = 'Use at least 12 characters with one letter and one number.';
        }

        if ($input['admin_password'] !== $input['admin_password_confirm']) {
            $errors['admin_password_confirm'] = 'The passwords do not match.';
        }

        if ($errors === [] && ! isset($input['skip_connection_check'])) {
            $connection = self::connectError($input);

            if ($connection !== null) {
                $errors['db_host'] = $connection;
            }
        }

        return $errors;
    }

    /**
     * @param array<string, string> $input
     */
    public static function renderEnv(array $input, string $encryptionKey): string
    {
        $input   = self::normalize($input);
        $https   = str_starts_with(strtolower($input['site_url']), 'https://');
        $secure  = $https ? 'true' : 'false';

        $lines = [
            'CI_ENVIRONMENT = production',
            '',
            'app.baseURL = ' . self::encodeEnv($input['site_url']),
            "app.indexPage = ''",
            "app.appTimezone = 'UTC'",
            "app.defaultLocale = 'en'",
            'app.forceGlobalSecureRequests = ' . $secure,
            'app.CSPEnabled = false',
            '',
            'pankh.appName = ' . self::encodeEnv($input['site_name']),
            "pankh.tagline = 'Your Courses. Your Platform.'",
            'pankh.supportEmail = ' . self::encodeEnv($input['admin_email']),
            '',
            'database.default.hostname = ' . self::encodeEnv($input['db_host']),
            'database.default.database = ' . self::encodeEnv($input['db_name']),
            'database.default.username = ' . self::encodeEnv($input['db_user']),
            'database.default.password = ' . self::encodeEnv($input['db_pass']),
            'database.default.DBDriver = MySQLi',
            'database.default.DBPrefix =',
            'database.default.port = ' . (int) $input['db_port'],
            'database.default.charset = utf8mb4',
            'database.default.DBCollat = utf8mb4_unicode_ci',
            '',
            'encryption.key = ' . self::encodeEnv($encryptionKey),
            '',
            "session.driver = 'CodeIgniter\\Session\\Handlers\\FileHandler'",
            "session.cookieName = 'pankh_session'",
            'session.expiration = 7200',
            'cookie.secure = ' . $secure,
            '',
            'logger.threshold = 4',
            '',
        ];

        return implode("\n", $lines);
    }

    public static function encodeEnv(string $value): string
    {
        if ($value === '') {
            return "''";
        }

        if (preg_match('/\A[A-Za-z0-9_.:\/@+-]+\z/', $value) === 1) {
            return $value;
        }

        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    public static function detectedSiteUrl(): string
    {
        $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $dir  = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));

        if (str_ends_with($dir, '/public')) {
            $dir = substr($dir, 0, -7);
        }

        $dir = rtrim($dir, '/');

        return ($https ? 'https' : 'http') . '://' . $host . ($dir === '' ? '/' : $dir . '/');
    }

    /**
     * @param list<array{label: string, ok: bool, detail: string}> $requirements
     * @param array<string, string> $errors
     * @param array<string, string> $old
     * @param array{site_name: string, admin_email: string, demo_email: string, demo_password: string}|null $done
     */
    private static function render(string $root, array $requirements, array $errors, array $old, ?array $done): void
    {
        $_SESSION['install_token'] = bin2hex(random_bytes(16));
        $token = $_SESSION['install_token'];
        $old   = $old === [] ? self::defaults() : $old;
        $blocked = self::failedRequirements($requirements) !== [];

        require __DIR__ . '/page.php';
    }

    /**
     * @param list<array{label: string, ok: bool, detail: string}> $requirements
     *
     * @return list<array{label: string, ok: bool, detail: string}>
     */
    private static function failedRequirements(array $requirements): array
    {
        return array_values(array_filter($requirements, static fn (array $item): bool => $item['ok'] !== true));
    }

    /**
     * @return array<string, string>
     */
    private static function defaults(): array
    {
        return [
            'db_host'     => 'localhost',
            'db_port'     => '3306',
            'db_name'     => '',
            'db_user'     => '',
            'db_pass'     => '',
            'site_name'   => 'Pankh LMS',
            'site_url'    => self::detectedSiteUrl(),
            'admin_name'  => '',
            'admin_email' => '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function submitted(): array
    {
        $fields = ['db_host', 'db_port', 'db_name', 'db_user', 'db_pass', 'site_name', 'site_url', 'admin_name', 'admin_email', 'admin_password', 'admin_password_confirm'];
        $values = [];

        foreach ($fields as $field) {
            $value = $_POST[$field] ?? '';
            $values[$field] = is_string($value) ? trim($value) : '';
        }

        return $values;
    }

    /**
     * @param array<string, string> $input
     *
     * @return array<string, string>
     */
    private static function normalize(array $input): array
    {
        $input['db_host']     = strtolower(trim((string) ($input['db_host'] ?? '')));
        $input['db_port']     = trim((string) ($input['db_port'] ?? '3306'));
        $input['db_name']     = trim((string) ($input['db_name'] ?? ''));
        $input['db_user']     = trim((string) ($input['db_user'] ?? ''));
        $input['db_pass']     = (string) ($input['db_pass'] ?? '');
        $input['site_name']   = trim((string) ($input['site_name'] ?? ''));
        $input['site_url']    = rtrim(trim((string) ($input['site_url'] ?? '')), '/') . '/';
        $input['admin_name']  = trim((string) ($input['admin_name'] ?? ''));
        $input['admin_email'] = strtolower(trim((string) ($input['admin_email'] ?? '')));
        $input['admin_password'] = (string) ($input['admin_password'] ?? '');
        $input['admin_password_confirm'] = (string) ($input['admin_password_confirm'] ?? '');

        if ($input['site_url'] === '/') {
            $input['site_url'] = '';
        }

        return $input;
    }

    /**
     * @param array<string, string> $input
     */
    private static function connectError(array $input): ?string
    {
        $connection = self::connect($input);

        if ($connection instanceof mysqli) {
            $connection->close();

            return null;
        }

        return $connection;
    }

    /**
     * @param array<string, string> $input
     */
    private static function assertDatabaseIsEmpty(array $input): void
    {
        $connection = self::connect($input);

        if (! $connection instanceof mysqli) {
            throw new RuntimeException($connection);
        }

        $tables = $connection->query("SHOW TABLES LIKE 'migrations'");
        $exists = $tables instanceof mysqli_result && $tables->num_rows > 0;
        $connection->close();

        if ($exists) {
            throw new RuntimeException('That database already contains Pankh LMS tables. Use an empty database.');
        }
    }

    /**
     * @param array<string, string> $input
     *
     * @return mysqli|string
     */
    private static function connect(array $input)
    {
        mysqli_report(MYSQLI_REPORT_OFF);
        $connection = mysqli_init();

        if ($connection === false) {
            return 'PHP could not start a database connection.';
        }

        $connection->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
        $connected = @$connection->real_connect(
            $input['db_host'],
            $input['db_user'],
            $input['db_pass'],
            $input['db_name'],
            (int) $input['db_port']
        );

        if ($connected !== true) {
            return 'Could not connect to the database. Check the host, database name, username, and password. Create the empty database before continuing.';
        }

        if (! $connection->set_charset('utf8mb4')) {
            $connection->close();

            return 'The database server does not accept the utf8mb4 character set.';
        }

        return $connection;
    }

    /**
     * @param array<string, string> $input
     */
    private static function exportInstallEnvironment(array $input, string $encryptionKey): void
    {
        $https = str_starts_with(strtolower($input['site_url']), 'https://');
        $vars  = [
            'CI_ENVIRONMENT'                    => 'production',
            'app.baseURL'                       => $input['site_url'],
            'app.forceGlobalSecureRequests'     => $https ? 'true' : 'false',
            'pankh.appName'                     => $input['site_name'],
            'pankh.supportEmail'                => $input['admin_email'],
            'database.default.hostname'         => $input['db_host'],
            'database.default.database'         => $input['db_name'],
            'database.default.username'         => $input['db_user'],
            'database.default.password'         => $input['db_pass'],
            'database.default.DBDriver'         => 'MySQLi',
            'database.default.port'             => (string) (int) $input['db_port'],
            'encryption.key'                    => $encryptionKey,
            'PANKH_ADMIN_NAME'                  => $input['admin_name'],
            'PANKH_ADMIN_EMAIL'                 => $input['admin_email'],
            'PANKH_ADMIN_PASSWORD'              => $input['admin_password'],
            'PANKH_SEED_DEMO'                   => '1',
        ];

        foreach ($vars as $name => $value) {
            $_ENV[$name]    = $value;
            $_SERVER[$name] = $value;
            putenv($name . '=' . $value);
        }
    }

    private static function forgetSecretEnvironment(): void
    {
        foreach (['PANKH_ADMIN_PASSWORD', 'PANKH_SEED_DEMO'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }
    }
}
