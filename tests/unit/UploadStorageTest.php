<?php

use App\Exceptions\UploadException;
use App\Libraries\UploadStorage;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\UsesTemporaryUploads;

/**
 * @internal
 */
final class UploadStorageTest extends CIUnitTestCase
{
    use UsesTemporaryUploads;

    private UploadStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTemporaryUploads();
        $this->storage = service('uploadStorage', false);
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryUploads();

        parent::tearDown();
    }

    public function testAvatarIsCenterCroppedToASquare(): void
    {
        $name = $this->storage->storeAvatar($this->uploaded($this->makePng(200, 80), 'wide.png'));
        $path = $this->storage->path(UploadStorage::AVATARS, $name);

        $this->assertNotNull($path);
        $this->assertSame([256, 256], array_slice(getimagesize($path) ?: [], 0, 2));
        $this->assertSame([$name], $this->storedFiles(UploadStorage::AVATARS));
    }

    public function testThumbnailIsReencodedWithRandomNameAndPayloadStripped(): void
    {
        $source = $this->makePng(80, 45, '<?php system($_GET["c"]); ?>');
        $name   = $this->storage->storeThumbnail($this->uploaded($source, 'cover.php.png'));

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $name);

        $path = $this->storage->path(UploadStorage::THUMBNAILS, $name);
        $this->assertNotNull($path);
        $this->assertStringStartsWith(realpath($this->uploadRoot), $path);
        $this->assertStringNotContainsString('<?php', (string) file_get_contents($path));
        $this->assertSame([80, 45], array_slice(getimagesize($path), 0, 2));
    }

    public function testLargeThumbnailsAreScaledDown(): void
    {
        $name = $this->storage->storeThumbnail($this->uploaded($this->makePng(2000, 1000), 'wide.png'));
        $size = getimagesize((string) $this->storage->path(UploadStorage::THUMBNAILS, $name));

        $this->assertSame([1280, 640], array_slice($size, 0, 2));
    }

    public function testNonImageThumbnailIsRejected(): void
    {
        $this->expectException(UploadException::class);

        $this->storage->storeThumbnail($this->uploaded($this->makeFile('<?php echo "x";', 'png'), 'shell.png'));
    }

    public function testOversizedImageDimensionsAreRejected(): void
    {
        config('Uploads')->thumbnailMaxDimension = 100;
        $storage = service('uploadStorage', false);

        $this->expectException(UploadException::class);
        $storage->storeThumbnail($this->uploaded($this->makePng(150, 50), 'big.png'));
    }

    public function testPdfIsStoredUnderGeneratedName(): void
    {
        $name = $this->storage->storePdf($this->uploaded($this->makePdf(), '../../evil name.pdf'));

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.pdf$/', $name);
        $this->assertNotNull($this->storage->path(UploadStorage::LESSON_FILES, $name));
        $this->assertSame([$name], $this->storedFiles(UploadStorage::LESSON_FILES));
    }

    public function testFileWithoutPdfSignatureIsRejected(): void
    {
        $this->expectException(UploadException::class);

        $this->storage->storePdf($this->uploaded($this->makeFile('<?php phpinfo();', 'pdf'), 'notes.pdf'));
    }

    public function testFailedUploadIsRejected(): void
    {
        $this->expectException(UploadException::class);

        $this->storage->storePdf(new UploadedFile($this->makePdf(), 'a.pdf', 'application/pdf', 10, UPLOAD_ERR_PARTIAL));
    }

    public function testPathRejectsTraversalAndUnknownNames(): void
    {
        $name = $this->storage->storePdf($this->uploaded($this->makePdf(), 'a.pdf'));

        foreach ([
            '../../app/Config/App.php',
            '..%2F..%2F.env',
            $name . '/../' . $name,
            'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.php',
            strtoupper($name),
            str_repeat('a', 32) . '.pdf',
            '',
        ] as $candidate) {
            $this->assertNull($this->storage->path(UploadStorage::LESSON_FILES, $candidate), $candidate);
        }

        $this->assertNull($this->storage->path(UploadStorage::THUMBNAILS, $name), 'Categories must not cross');
        $this->assertNull($this->storage->path('../lesson-files', $name));
    }

    public function testDeleteRemovesOnlyTheNamedFile(): void
    {
        $keep   = $this->storage->storePdf($this->uploaded($this->makePdf(), 'a.pdf'));
        $remove = $this->storage->storePdf($this->uploaded($this->makePdf(), 'b.pdf'));

        $this->storage->delete(UploadStorage::LESSON_FILES, $remove);
        $this->storage->delete(UploadStorage::LESSON_FILES, '../index.html');

        $this->assertSame([$keep], $this->storedFiles(UploadStorage::LESSON_FILES));
    }

    public function testEffectiveLimitRespectsPhpIniCaps(): void
    {
        $iniKb = intdiv((int) ini_parse_quantity((string) ini_get('upload_max_filesize')), 1024);

        $this->assertSame(min(1, $iniKb ?: 1), UploadStorage::effectiveMaxKb(1));
        $this->assertLessThanOrEqual($iniKb, UploadStorage::effectiveMaxKb(PHP_INT_MAX >> 20));
        $this->assertSame('2 MB', UploadStorage::formatKb(2048));
        $this->assertSame('1.5 MB', UploadStorage::formatKb(1536));
        $this->assertSame('512 KB', UploadStorage::formatKb(512));
    }

    private function uploaded(string $path, string $clientName): UploadedFile
    {
        return new UploadedFile($path, $clientName, mime_content_type($path) ?: null, filesize($path), UPLOAD_ERR_OK);
    }
}
