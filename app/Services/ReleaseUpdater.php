<?php

namespace App\Services;

use App\Exceptions\UpdateException;
use Closure;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

/**
 * Installs a newer MGV Learn release from the admin Updates page.
 *
 * The site files and database are backed up first. Settings and uploads are
 * left in place. Database migrations run after the new files are in place.
 * If the install does not finish, the backup is put back. A later admin page
 * also restores a backup when a previous install stopped halfway.
 */
class ReleaseUpdater
{
    public const ARCHIVE_URL = 'https://github.com/madhumaglobal/mgv-learn/archive/refs/tags/v%s.zip';

    /**
     * Local data an update must not replace.
     *
     * @var list<string>
     */
    private const PRESERVE = [
        '.env',
        'writable/uploads',
        'writable/backups',
        'writable/logs',
        'writable/session',
        'writable/cache',
        'writable/updates',
        'writable/installed.lock',
    ];

    private ?string $rootPath;

    /** @var (Closure(string): string)|null */
    private ?Closure $downloader;

    /** @var (Closure(): void)|null */
    private ?Closure $migrator;

    private ?BaseConnection $database;

    /** @var (Closure(string): void)|null */
    private ?Closure $downloadReporter;

    /**
     * @param (Closure(string): string)|null $downloader Returns a local zip path for a version
     * @param (Closure(): void)|null         $migrator   Runs database migrations
     * @param (Closure(string): void)|null   $downloadReporter Records the update download with Madhuma Global
     */
    public function __construct(
        ?string $root = null,
        ?Closure $downloader = null,
        ?Closure $migrator = null,
        ?BaseConnection $database = null,
        ?Closure $downloadReporter = null,
    ) {
        $this->rootPath         = $root;
        $this->downloader       = $downloader;
        $this->migrator         = $migrator;
        $this->database         = $database;
        $this->downloadReporter = $downloadReporter;
    }

    /**
     * Restores the previous release when an install stopped after it had
     * started changing the site. Does nothing while an install is still running.
     */
    public function recoverIfNeeded(): void
    {
        if (! is_file($this->pendingPath())) {
            return;
        }

        $this->withLock(function (): void {
            $this->recoverUnlocked();
        }, true);
    }

    /**
     * Downloads the release, backs up this site, installs the files, and migrates.
     */
    public function install(string $version): void
    {
        $this->withLock(function () use ($version): void {
            $this->recoverUnlocked();
            $this->installUnlocked($version);
        });
    }

    private function installUnlocked(string $version): void
    {
        @set_time_limit(0);
        ignore_user_abort(true);

        $version = $this->normalizeVersion($version);

        if ($version === null) {
            throw new UpdateException('That release cannot be installed.');
        }

        $installed = $this->readVersion($this->root() . 'app/Config/MGV.php');

        if ($installed !== null && version_compare($installed, $version, '>=')) {
            throw new UpdateException('This site is already running that release.');
        }

        if (! class_exists(ZipArchive::class)) {
            throw new UpdateException('This server needs the PHP zip extension before an update can be installed. Nothing was changed.');
        }

        $this->ensureDirectory($this->root() . 'writable/updates');
        $packageZip = $this->root() . 'writable/updates/package.zip';
        $extracted  = $this->root() . 'writable/updates/package';

        try {
            $this->download($version, $packageZip);
            $this->reportDownload($version);
            $this->extract($packageZip, $extracted);
            $packageRoot = $this->packageRoot($extracted);
            $packaged    = $this->readVersion($packageRoot . 'app/Config/MGV.php');

            if ($packaged !== $version) {
                throw new UpdateException('The downloaded release does not match the update. Nothing was changed.');
            }

            $backupRelative = 'writable/backups/release-' . $version . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
            $this->ensureDirectory($this->root() . $backupRelative . '/files');
            $this->backupDatabase($this->root() . $backupRelative . '/database.sql');

            $manifest = ['overwritten' => [], 'created' => []];
            $this->savePending($backupRelative, $manifest);
            $this->applyPackage($packageRoot, $backupRelative, $manifest);
            $this->migrate();
            $this->clearPending();
        } catch (UpdateException $exception) {
            $this->restorePending($exception);

            throw $exception;
        } catch (Throwable $exception) {
            log_message('error', 'Release install failed: {message}', ['message' => $exception->getMessage()]);
            $this->restorePending(null);

            throw new UpdateException('The update could not be installed.');
        } finally {
            $this->deleteTree($extracted);
            if (is_file($packageZip)) {
                @unlink($packageZip);
            }
        }
    }

    private function restorePending(?UpdateException $already): void
    {
        if (! is_file($this->pendingPath())) {
            if ($already !== null) {
                return;
            }

            throw new UpdateException('The update could not be installed. Nothing was changed.');
        }

        try {
            $this->recoverUnlocked();
        } catch (Throwable $exception) {
            log_message('error', 'Release rollback failed: {message}', ['message' => $exception->getMessage()]);

            throw new UpdateException('The update failed and the site could not be restored. A backup is still stored on the server.');
        }

        throw new UpdateException('The update did not finish, so this site was restored to the previous release.');
    }

    private function recoverUnlocked(): void
    {
        $pending = $this->pendingPath();

        if (! is_file($pending)) {
            return;
        }

        $decoded = json_decode((string) file_get_contents($pending), true);

        if (! is_array($decoded) || ! is_string($decoded['backup'] ?? null)) {
            throw new UpdateException('The backup could not be read.');
        }

        $backup = $this->safeRelative($decoded['backup']);
        $manifest = [
            'overwritten' => $this->relativeList($decoded['overwritten'] ?? []),
            'created'     => $this->relativeList($decoded['created'] ?? []),
        ];

        foreach (array_reverse($manifest['created']) as $relative) {
            $path = $this->path($relative);

            if (is_file($path)) {
                @unlink($path);
            }
        }

        foreach ($manifest['overwritten'] as $relative) {
            $from = $this->root() . str_replace('/', DIRECTORY_SEPARATOR, $backup) . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $to   = $this->path($relative);

            if (! is_file($from) || ! copy($from, $to)) {
                throw new UpdateException('The previous files could not be restored.');
            }

            $this->invalidate($to);
        }

        $database = $this->root() . str_replace('/', DIRECTORY_SEPARATOR, $backup) . DIRECTORY_SEPARATOR . 'database.sql';

        if (! is_file($database)) {
            throw new UpdateException('The database backup could not be restored.');
        }

        $this->restoreDatabase($database);
        $this->clearPending();
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<string>
     */
    private function relativeList(mixed $values): array
    {
        if (! is_array($values)) {
            throw new UpdateException('The backup could not be read.');
        }

        $relative = [];

        foreach ($values as $value) {
            if (! is_string($value)) {
                throw new UpdateException('The backup could not be read.');
            }

            $relative[] = $this->safeRelative($value);
        }

        return $relative;
    }

    private function download(string $version, string $target): void
    {
        if ($this->downloader !== null) {
            $source = ($this->downloader)($version);

            if (! is_file($source) || ! copy($source, $target)) {
                throw new UpdateException('The release could not be downloaded.');
            }

            return;
        }

        $url    = sprintf(self::ARCHIVE_URL, $version);
        $handle = fopen($target, 'wb');

        if ($handle === false) {
            throw new UpdateException('The release could not be downloaded.');
        }

        $curl = curl_init($url);

        if ($curl === false) {
            fclose($handle);

            throw new UpdateException('The release could not be downloaded.');
        }

        curl_setopt_array($curl, [
            CURLOPT_FILE           => $handle,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_USERAGENT      => 'MGV-Learn/' . ($this->readVersion($this->root() . 'app/Config/MGV.php') ?? 'update'),
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        ]);

        $ok     = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        fclose($handle);

        $header = is_file($target) ? (string) file_get_contents($target, false, null, 0, 2) : '';

        if ($ok !== true || $status !== 200 || $header !== 'PK') {
            @unlink($target);

            throw new UpdateException('The release could not be downloaded. Try again in a few minutes. Nothing was changed.');
        }
    }

    private function reportDownload(string $version): void
    {
        try {
            if ($this->downloadReporter !== null) {
                ($this->downloadReporter)($version);

                return;
            }

            if (ENVIRONMENT === 'testing') {
                return;
            }

            service('updateDownloadReport')->record($version);
        } catch (Throwable) {
            // The update must continue if Madhuma Global is unreachable.
        }
    }

    private function extract(string $zipPath, string $destination): void
    {
        $this->deleteTree($destination);
        $this->ensureDirectory($destination);

        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new UpdateException('The release archive is not valid.');
        }

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if (! is_string($name) || $this->unsafeArchiveName($name)) {
                $zip->close();

                throw new UpdateException('The release archive is not valid.');
            }
        }

        $extracted = $zip->extractTo($destination);
        $zip->close();

        if ($extracted !== true) {
            throw new UpdateException('The release archive is not valid.');
        }
    }

    private function unsafeArchiveName(string $name): bool
    {
        $name = str_replace('\\', '/', $name);

        return $name === ''
            || str_starts_with($name, '/')
            || str_contains($name, '../')
            || str_starts_with($name, '../');
    }

    private function packageRoot(string $extracted): string
    {
        $candidates = [rtrim($extracted, '/\\')];

        foreach (scandir($extracted) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $extracted . DIRECTORY_SEPARATOR . $name;

            if (is_dir($path)) {
                $candidates[] = $path;
            }
        }

        foreach ($candidates as $directory) {
            if (is_file($directory . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'MGV.php')) {
                return $directory . DIRECTORY_SEPARATOR;
            }
        }

        throw new UpdateException('The release archive is not valid.');
    }

    /**
     * @param array{overwritten: list<string>, created: list<string>} $manifest
     */
    private function applyPackage(string $packageRoot, string $backupRelative, array &$manifest): void
    {
        foreach ($this->packageFiles($packageRoot) as $relative) {
            $source      = $packageRoot . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $destination = $this->path($relative);

            if (is_link($source) || ! is_file($source)) {
                continue;
            }

            if (is_file($destination)) {
                $backup = $this->root() . str_replace('/', DIRECTORY_SEPARATOR, $backupRelative) . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
                $this->ensureDirectory(dirname($backup));

                if (! copy($destination, $backup)) {
                    throw new UpdateException('The backup could not be saved.');
                }

                $manifest['overwritten'][] = $relative;
            } else {
                $manifest['created'][] = $relative;
            }

            $this->savePending($backupRelative, $manifest);
            $this->ensureDirectory(dirname($destination));

            if (! copy($source, $destination)) {
                throw new UpdateException('The release could not be copied into place.');
            }

            $this->invalidate($destination);
        }
    }

    /**
     * @return list<string>
     */
    private function packageFiles(string $packageRoot): array
    {
        $files = [];

        $walk = function (string $directory, string $prefix) use (&$walk, &$files): void {
            foreach (scandir($directory) ?: [] as $name) {
                if ($name === '.' || $name === '..' || $name === '.git') {
                    continue;
                }

                $relative = $prefix === '' ? $name : $prefix . '/' . $name;

                if ($this->preserved($relative)) {
                    continue;
                }

                $path = $directory . DIRECTORY_SEPARATOR . $name;

                if (is_link($path)) {
                    continue;
                }

                if (is_dir($path)) {
                    $walk($path, $relative);
                } elseif (is_file($path)) {
                    $files[] = $relative;
                }
            }
        };

        $walk(rtrim($packageRoot, '/\\'), '');

        return $files;
    }

    private function preserved(string $relative): bool
    {
        foreach (self::PRESERVE as $keep) {
            if ($relative === $keep || str_starts_with($relative, $keep . '/')) {
                return true;
            }
        }

        return false;
    }

    private function migrate(): void
    {
        if ($this->migrator !== null) {
            ($this->migrator)();

            return;
        }

        $runner = Services::migrations(null, null, false);

        if (! $runner instanceof \CodeIgniter\Database\MigrationRunner || $runner->latest() === false) {
            throw new UpdateException('The database update did not finish.');
        }
    }

    private function backupDatabase(string $file): void
    {
        $db     = $this->database();
        $token  = bin2hex(random_bytes(16));
        $handle = fopen($file, 'wb');

        if ($handle === false) {
            throw new UpdateException('The database backup could not be created.');
        }

        $write = static function (string $sql) use ($handle, $token): void {
            if (fwrite($handle, $token . "\n" . trim($sql) . "\n") === false) {
                throw new UpdateException('The database backup could not be created.');
            }
        };

        try {
            fwrite($handle, 'MGVBACKUP ' . $token . "\n");
            $write($db->getPlatform() === 'SQLite3' ? 'PRAGMA foreign_keys=OFF' : 'SET FOREIGN_KEY_CHECKS=0');

            $listed = $db->listTables();

            if (! is_array($listed)) {
                throw new UpdateException('The database backup could not be created.');
            }

            $tables = array_values(array_filter(
                $listed,
                static fn (string $table): bool => ! str_starts_with($table, 'sqlite_')
            ));

            foreach ($tables as $table) {
                $write('DROP TABLE IF EXISTS ' . $db->protectIdentifiers($table));
            }

            foreach ($tables as $table) {
                $write($this->createTableSql($db, $table));
                $this->writeInserts($db, $table, $write);
            }

            $write($db->getPlatform() === 'SQLite3' ? 'PRAGMA foreign_keys=ON' : 'SET FOREIGN_KEY_CHECKS=1');
        } catch (UpdateException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            log_message('error', 'Database backup failed: {message}', ['message' => $exception->getMessage()]);

            throw new UpdateException('The database backup could not be created.');
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param Closure(string): void $write
     */
    private function writeInserts(BaseConnection $db, string $table, Closure $write): void
    {
        $query = $db->query('SELECT * FROM ' . $db->protectIdentifiers($table));

        if ($query === false) {
            throw new UpdateException('The database backup could not be created.');
        }

        $rows = $query->getResultArray();

        foreach ($rows as $row) {
            $columns = [];
            $values  = [];

            foreach ($row as $column => $value) {
                $columns[] = $db->protectIdentifiers((string) $column);
                $values[]  = $db->escape($value);
            }

            $write(
                'INSERT INTO ' . $db->protectIdentifiers($table)
                . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')'
            );
        }
    }

    private function createTableSql(BaseConnection $db, string $table): string
    {
        if ($db->getPlatform() === 'SQLite3') {
            $row = $db->query(
                'SELECT sql FROM sqlite_master WHERE type = ' . $db->escape('table') . ' AND name = ' . $db->escape($table)
            )->getRowArray();
            $sql = is_array($row) ? (string) ($row['sql'] ?? '') : '';

            if ($sql === '') {
                throw new UpdateException('The database backup could not be created.');
            }

            return $sql;
        }

        $row = $db->query('SHOW CREATE TABLE ' . $db->protectIdentifiers($table))->getRowArray();

        if (is_array($row)) {
            foreach ($row as $key => $value) {
                if (is_string($key) && strcasecmp($key, 'Create Table') === 0 && is_string($value) && $value !== '') {
                    return $value;
                }
            }
        }

        throw new UpdateException('The database backup could not be created.');
    }

    private function restoreDatabase(string $file): void
    {
        $raw = file_get_contents($file);

        if (! is_string($raw) || preg_match('/\AMGVBACKUP ([a-f0-9]{32})\n/', $raw, $matches) !== 1) {
            throw new UpdateException('The database backup could not be restored.');
        }

        $parts = explode($matches[1] . "\n", substr($raw, strlen($matches[0])));
        $db    = $this->database();

        foreach ($parts as $statement) {
            $statement = trim($statement);

            if ($statement === '') {
                continue;
            }

            try {
                $result = $db->query($statement);
            } catch (Throwable $exception) {
                log_message('error', 'Database restore failed: {message}', ['message' => $exception->getMessage()]);

                throw new UpdateException('The database backup could not be restored.');
            }

            if ($result === false) {
                throw new UpdateException('The database backup could not be restored.');
            }
        }
    }

    private function database(): BaseConnection
    {
        return $this->database ?? db_connect();
    }

    /**
     * @param array{overwritten: list<string>, created: list<string>} $manifest
     */
    private function savePending(string $backupRelative, array $manifest): void
    {
        $payload = json_encode([
            'backup'      => $this->safeRelative($backupRelative),
            'overwritten' => $manifest['overwritten'],
            'created'     => $manifest['created'],
        ], JSON_THROW_ON_ERROR);
        $path = $this->pendingPath();
        $temp = $path . '.tmp';

        if (file_put_contents($temp, $payload) === false || ! rename($temp, $path)) {
            throw new UpdateException('The backup could not be saved.');
        }
    }

    private function clearPending(): void
    {
        $path = $this->pendingPath();

        if (! is_file($path)) {
            return;
        }

        if (! @unlink($path) && is_file($path)) {
            @rename($path, $path . '.done');
        }
    }

    private function pendingPath(): string
    {
        return $this->root() . 'writable/updates/pending.json';
    }

    /**
     * @param Closure(): void $action
     */
    private function withLock(Closure $action, bool $quiet = false): void
    {
        $this->ensureDirectory($this->root() . 'writable/updates');
        $handle = fopen($this->root() . 'writable/updates/update.lock', 'c');

        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            if ($quiet) {
                return;
            }

            throw new UpdateException('An update is already running.');
        }

        try {
            $action();
        } catch (Throwable $exception) {
            if (! $quiet) {
                throw $exception;
            }

            log_message('error', 'Update recovery failed: {message}', ['message' => $exception->getMessage()]);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function readVersion(string $file): ?string
    {
        $contents = @file_get_contents($file);

        if (! is_string($contents) || preg_match('/\$version\s*=\s*\'([^\']+)\'/', $contents, $matches) !== 1) {
            return null;
        }

        return $this->normalizeVersion($matches[1]);
    }

    private function normalizeVersion(string $version): ?string
    {
        $version = preg_replace('/^[vV]/', '', trim($version)) ?? '';

        if (! preg_match('/^\d+\.\d+\.\d+(?:[-.][0-9A-Za-z.]+)?$/', $version)) {
            return null;
        }

        return $version;
    }

    private function safeRelative(string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);

        if (
            $relative === ''
            || str_starts_with($relative, '/')
            || str_contains($relative, "\0")
            || preg_match('#(^|/)\.\.(/|$)#', $relative) === 1
        ) {
            throw new UpdateException('The backup could not be read.');
        }

        return $relative;
    }

    private function path(string $relative): string
    {
        return $this->root() . str_replace('/', DIRECTORY_SEPARATOR, $this->safeRelative($relative));
    }

    private function root(): string
    {
        $root = $this->rootPath ?? ROOTPATH;

        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR;
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new UpdateException('The backup could not be saved.');
        }
    }

    private function invalidate(string $file): void
    {
        if (function_exists('opcache_invalidate') && str_ends_with($file, '.php')) {
            opcache_invalidate($file, true);
        }
    }

    private function deleteTree(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($directory);
    }
}
