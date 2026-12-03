<?php

namespace Tests\Support;

use CodeIgniter\Test\TestResponse;
use Config\Uploads;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Points upload storage at a throwaway directory and builds upload fixtures.
 * Call useTemporaryUploads() after parent::setUp() and removeTemporaryUploads()
 * in tearDown().
 */
trait UsesTemporaryUploads
{
    protected string $uploadRoot = '';

    protected string $fixtureRoot = '';

    protected function useTemporaryUploads(): void
    {
        $base              = WRITEPATH . 'uploads-test' . DIRECTORY_SEPARATOR . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR;
        $this->uploadRoot  = $base . 'storage' . DIRECTORY_SEPARATOR;
        $this->fixtureRoot = $base . 'fixtures' . DIRECTORY_SEPARATOR;

        mkdir($this->fixtureRoot, 0755, true);
        config(Uploads::class)->storagePath = $this->uploadRoot;
    }

    protected function removeTemporaryUploads(): void
    {
        service('superglobals')->setFilesArray([]);

        $base = dirname($this->uploadRoot);

        if ($this->uploadRoot === '' || ! is_dir($base)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($base);
        @rmdir(dirname($base));
    }

    /**
     * @return list<string> Filenames stored in an upload category
     */
    protected function storedFiles(string $category): array
    {
        $directory = $this->uploadRoot . $category;

        if (! is_dir($directory)) {
            return [];
        }

        return array_values(array_filter(
            scandir($directory) ?: [],
            static fn (string $name): bool => ! in_array($name, ['.', '..', 'index.html'], true)
        ));
    }

    protected function makePng(int $width = 64, int $height = 36, string $appended = ''): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 29, 78, 216));
        $path = $this->fixtureRoot . bin2hex(random_bytes(4)) . '.png';
        imagepng($image, $path);

        if ($appended !== '') {
            file_put_contents($path, $appended, FILE_APPEND);
        }

        return $path;
    }

    protected function makePdf(): string
    {
        $path = $this->fixtureRoot . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

        return $path;
    }

    protected function makeFile(string $contents, string $extension): string
    {
        $path = $this->fixtureRoot . bin2hex(random_bytes(4)) . '.' . $extension;
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * A $_FILES entry for a fixture file.
     *
     * @return array<string, mixed>
     */
    protected function fileEntry(string $path, string $clientName, ?string $type = null, int $error = UPLOAD_ERR_OK): array
    {
        return [
            'name'     => $clientName,
            'type'     => $type ?? (mime_content_type($path) ?: 'application/octet-stream'),
            'tmp_name' => $path,
            'error'    => $error,
            'size'     => is_file($path) ? filesize($path) : 0,
        ];
    }

    /**
     * Sends a POST request with simulated multipart uploads.
     *
     * @param array<string, mixed>                $params
     * @param array<string, array<string, mixed>> $files  Field name => fileEntry()
     */
    protected function postWithFiles(string $uri, array $params, array $files): TestResponse
    {
        service('superglobals')->setFilesArray($files);

        try {
            return $this->post($uri, $params);
        } finally {
            service('superglobals')->setFilesArray([]);
        }
    }
}
