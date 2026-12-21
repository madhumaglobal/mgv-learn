<?php

use App\Exceptions\UpdateException;
use App\Services\ReleaseUpdater;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ReleaseUpdaterTest extends CIUnitTestCase
{
    private string $root;

    private ?BaseConnection $connection = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/mgv-update-' . bin2hex(random_bytes(4));
        mkdir($this->root, 0755, true);
    }

    protected function tearDown(): void
    {
        if ($this->connection !== null) {
            $this->connection->close();
            $this->connection = null;
        }

        $this->deleteTree($this->root);

        parent::tearDown();
    }

    public function testInstallKeepsSettingsAndUploadsThenRunsMigrations(): void
    {
        $this->requireZip();
        $this->seedSite('1.0.0');
        $this->connection = $this->database("it's done; still one");
        $zip = $this->zipPackage('1.2.0', [
            'app/Config/MGV.php'    => $this->mgv('1.2.0'),
            'app/Old.php'           => 'NEW',
            'app/New.php'           => 'FRESH',
            '.env'                  => 'package-env',
            'writable/uploads/evil.txt' => 'nope',
        ]);
        $migrated = false;

        $updater = new ReleaseUpdater(
            $this->root,
            static fn (string $version): string => $zip,
            function () use (&$migrated): void {
                $migrated = true;
                $this->connection?->query("UPDATE notes SET body = 'migrated'");
            },
            $this->connection
        );

        $updater->install('1.2.0');

        $this->assertTrue($migrated);
        $this->assertSame('NEW', file_get_contents($this->root . '/app/Old.php'));
        $this->assertSame('FRESH', file_get_contents($this->root . '/app/New.php'));
        $this->assertStringContainsString("\$version = '1.2.0'", (string) file_get_contents($this->root . '/app/Config/MGV.php'));
        $this->assertSame('secret', file_get_contents($this->root . '/.env'));
        $this->assertSame('keep', file_get_contents($this->root . '/writable/uploads/keep.txt'));
        $this->assertFileDoesNotExist($this->root . '/writable/uploads/evil.txt');
        $this->assertSame('migrated', $this->note());
        $this->assertFileDoesNotExist($this->root . '/writable/updates/pending.json');
        $this->assertFileDoesNotExist($this->root . '/writable/updates/package.zip');

        $backups = glob($this->root . '/writable/backups/release-1.2.0-*', GLOB_ONLYDIR);
        $this->assertCount(1, $backups);
        $this->assertSame('OLD', file_get_contents($backups[0] . '/files/app/Old.php'));
        $backupSql = (string) file_get_contents($backups[0] . '/database.sql');
        $this->assertStringContainsString('MGVBACKUP', $backupSql);
        $this->assertStringContainsString('still one', $backupSql);
    }

    public function testASuccessfulInstallReportsTheDownload(): void
    {
        $this->requireZip();
        $this->seedSite('1.0.0');
        $this->connection = $this->database('before');
        $zip = $this->zipPackage('1.2.0', [
            'app/Config/MGV.php' => $this->mgv('1.2.0'),
            'app/Old.php'        => 'NEW',
        ]);
        $reported = null;

        $updater = new ReleaseUpdater(
            $this->root,
            static fn (string $version): string => $zip,
            static function (): void {
            },
            $this->connection,
            static function (string $version) use (&$reported): void {
                $reported = $version;
            }
        );

        $updater->install('1.2.0');

        $this->assertSame('1.2.0', $reported);
        $this->assertSame('NEW', file_get_contents($this->root . '/app/Old.php'));
    }

    public function testAFailedDownloadIsNotReported(): void
    {
        $this->requireZip();
        $this->seedSite('1.0.0');
        $this->connection = $this->database('before');
        $reported = false;

        $updater = new ReleaseUpdater(
            $this->root,
            static fn (): string => sys_get_temp_dir() . '/missing-mgv-release.zip',
            static function (): void {
            },
            $this->connection,
            static function () use (&$reported): void {
                $reported = true;
            }
        );

        try {
            $updater->install('1.2.0');
            $this->fail('A missing package should have stopped the install.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('could not be downloaded', $exception->getMessage());
        }

        $this->assertFalse($reported);
        $this->assertSame('OLD', file_get_contents($this->root . '/app/Old.php'));
    }

    public function testAFailedDownloadReportDoesNotStopTheInstall(): void
    {
        $this->requireZip();
        $this->seedSite('1.0.0');
        $this->connection = $this->database('before');
        $zip = $this->zipPackage('1.2.0', [
            'app/Config/MGV.php' => $this->mgv('1.2.0'),
            'app/Old.php'        => 'NEW',
        ]);

        $updater = new ReleaseUpdater(
            $this->root,
            static fn (string $version): string => $zip,
            static function (): void {
            },
            $this->connection,
            static function (): void {
                throw new RuntimeException('Madhuma Global is unreachable');
            }
        );

        $updater->install('1.2.0');

        $this->assertSame('NEW', file_get_contents($this->root . '/app/Old.php'));
        $this->assertStringContainsString("\$version = '1.2.0'", (string) file_get_contents($this->root . '/app/Config/MGV.php'));
    }

    public function testAFailedMigrationRestoresFilesAndTheDatabase(): void
    {
        $this->requireZip();
        $this->seedSite('1.0.0');
        $original = "it's done; still one";
        $this->connection = $this->database($original);
        $zip = $this->zipPackage('1.2.0', [
            'app/Config/MGV.php' => $this->mgv('1.2.0'),
            'app/Old.php'        => 'NEW',
            'app/New.php'        => 'FRESH',
        ]);

        $updater = new ReleaseUpdater(
            $this->root,
            static fn (string $version): string => $zip,
            function (): void {
                $this->connection?->query('DELETE FROM notes');

                throw new RuntimeException('migration exploded');
            },
            $this->connection
        );

        try {
            $updater->install('1.2.0');
            $this->fail('The failed install should have been reported.');
        } catch (UpdateException $exception) {
            $this->assertSame('The update did not finish, so this site was restored to the previous release.', $exception->getMessage());
        }

        $this->assertSame('OLD', file_get_contents($this->root . '/app/Old.php'));
        $this->assertFileDoesNotExist($this->root . '/app/New.php');
        $this->assertStringContainsString("\$version = '1.0.0'", (string) file_get_contents($this->root . '/app/Config/MGV.php'));
        $this->assertSame($original, $this->note());
        $this->assertFileDoesNotExist($this->root . '/writable/updates/pending.json');
        $this->assertNotEmpty(glob($this->root . '/writable/backups/release-1.2.0-*', GLOB_ONLYDIR));
    }

    public function testAnArchiveThatEscapesItsFolderIsRejected(): void
    {
        $this->requireZip();
        $this->seedSite('1.0.0');
        $this->connection = $this->database('before');
        $zip = $this->zipPackage('1.2.0', [
            'app/Config/MGV.php' => $this->mgv('1.2.0'),
        ], '../owned.php');

        $updater = new ReleaseUpdater($this->root, static fn (): string => $zip, static function (): void {
        }, $this->connection);

        try {
            $updater->install('1.2.0');
            $this->fail('A zip slip should have been rejected.');
        } catch (UpdateException $exception) {
            $this->assertSame('The release archive is not valid.', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->root . '/owned.php');
        $this->assertFileDoesNotExist(dirname($this->root) . '/owned.php');
        $this->assertSame('OLD', file_get_contents($this->root . '/app/Old.php'));
        $this->assertSame('before', $this->note());
    }

    public function testAPackageForADifferentVersionIsRejectedBeforeAnythingChanges(): void
    {
        $this->requireZip();
        $this->seedSite('1.0.0');
        $this->connection = $this->database('before');
        $zip = $this->zipPackage('9.9.9', [
            'app/Config/MGV.php' => $this->mgv('9.9.9'),
            'app/Old.php'        => 'NEW',
        ]);

        $updater = new ReleaseUpdater($this->root, static fn (): string => $zip, static function (): void {
            throw new RuntimeException('Migrations should not run.');
        }, $this->connection);

        try {
            $updater->install('1.2.0');
            $this->fail('A mismatched package should have been rejected.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('does not match', $exception->getMessage());
            $this->assertStringContainsString('Nothing was changed', $exception->getMessage());
        }

        $this->assertSame('OLD', file_get_contents($this->root . '/app/Old.php'));
        $this->assertSame('before', $this->note());
        $this->assertSame([], glob($this->root . '/writable/backups/*', GLOB_ONLYDIR) ?: []);
    }

    public function testTheInstalledReleaseIsNotInstalledAgain(): void
    {
        $this->seedSite('1.2.0');
        $this->connection = $this->database('before');
        $called = false;

        $updater = new ReleaseUpdater(
            $this->root,
            static function () use (&$called): string {
                $called = true;

                return '';
            },
            null,
            $this->connection
        );

        try {
            $updater->install('v1.2.0');
            $this->fail('The current release should have been refused.');
        } catch (UpdateException $exception) {
            $this->assertSame('This site is already running that release.', $exception->getMessage());
        }

        $this->assertFalse($called);
    }

    public function testAVersionThatIsNotAReleaseNumberIsRefused(): void
    {
        $this->seedSite('1.0.0');
        $updater = new ReleaseUpdater($this->root);

        try {
            $updater->install('../1.2.0');
            $this->fail('An unsafe version should have been refused.');
        } catch (UpdateException $exception) {
            $this->assertSame('That release cannot be installed.', $exception->getMessage());
        }
    }

    public function testAnInterruptedInstallIsRestoredOnTheNextAdminPage(): void
    {
        $this->seedSite('1.0.0');
        $original = "it's done; still one";
        $this->connection = $this->database($original);
        $updater  = new ReleaseUpdater($this->root, null, null, $this->connection);
        $backup   = 'writable/backups/release-1.2.0-manual';

        mkdir($this->root . '/writable/backups/release-1.2.0-manual/files/app', 0755, true);
        copy($this->root . '/app/Old.php', $this->root . '/' . $backup . '/files/app/Old.php');

        $backupDatabase = new ReflectionMethod(ReleaseUpdater::class, 'backupDatabase');
        $backupDatabase->invoke($updater, $this->root . '/' . $backup . '/database.sql');

        file_put_contents($this->root . '/app/Old.php', 'CHANGED');
        file_put_contents($this->root . '/app/New.php', 'FRESH');
        $this->connection->query("UPDATE notes SET body = 'changed'");
        $this->put('writable/updates/pending.json', json_encode([
            'backup'      => $backup,
            'overwritten' => ['app/Old.php'],
            'created'     => ['app/New.php'],
        ], JSON_THROW_ON_ERROR));

        $updater->recoverIfNeeded();

        $this->assertSame('OLD', file_get_contents($this->root . '/app/Old.php'));
        $this->assertFileDoesNotExist($this->root . '/app/New.php');
        $this->assertSame($original, $this->note());
        $this->assertFileDoesNotExist($this->root . '/writable/updates/pending.json');
        $this->assertFileExists($this->root . '/' . $backup . '/database.sql');
    }

    private function requireZip(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The PHP zip extension is required.');
        }
    }

    private function seedSite(string $version): void
    {
        $this->put('app/Config/MGV.php', $this->mgv($version));
        $this->put('app/Old.php', 'OLD');
        $this->put('.env', 'secret');
        $this->put('writable/uploads/keep.txt', 'keep');
    }

    private function mgv(string $version): string
    {
        return "<?php\nnamespace Config;\nclass MGV\n{\n    public string \$version = '{$version}';\n}\n";
    }

    /**
     * @param array<string, string> $files
     */
    private function zipPackage(string $version, array $files, ?string $extra = null): string
    {
        $path = $this->root . '/source.zip';
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);

        foreach ($files as $name => $contents) {
            $zip->addFromString('mgv-learn-' . $version . '/' . $name, $contents);
        }

        if ($extra !== null) {
            $zip->addFromString($extra, 'nope');
        }

        $zip->close();

        return $path;
    }

    private function database(string $body): BaseConnection
    {
        $file = $this->root . '/data.sqlite';
        touch($file);

        $db = \Config\Database::connect([
            'database'    => $file,
            'DBDriver'    => 'SQLite3',
            'DBPrefix'    => '',
            'DBDebug'     => true,
            'foreignKeys' => true,
            'busyTimeout' => 1000,
        ], false);
        $db->query('CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT)');
        $db->query('INSERT INTO notes (body) VALUES (' . $db->escape($body) . ')');

        return $db;
    }

    private function note(): string
    {
        $row = $this->connection?->query('SELECT body FROM notes')->getRowArray();

        return is_array($row) ? (string) ($row['body'] ?? '') : '';
    }

    private function put(string $relative, string $contents): void
    {
        $path = $this->root . '/' . $relative;
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($path, $contents);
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
