<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Exceptions\UploadException;
use App\Libraries\ContentImages;
use App\Libraries\UploadStorage;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Uploads images inserted through the formatting editor.
 */
class ContentImageController extends BaseController
{
    public function create(): ResponseInterface
    {
        $storage = service('uploadStorage');
        $file    = $this->request->getFile('image');

        if (! $file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->reply(422, ['error' => 'Choose an image to upload.']);
        }

        if ($file->getError() !== UPLOAD_ERR_OK) {
            return $this->reply(422, ['error' => UploadStorage::describeError($file, 'image', $storage->contentImageMaxKb())]);
        }

        try {
            $filename = $storage->storeContentImage($file);
        } catch (UploadException $exception) {
            return $this->reply(422, ['error' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            log_message('error', 'Uploading content image failed: {message}', ['message' => $exception->getMessage()]);

            return $this->reply(500, ['error' => 'The image could not be uploaded. Please try again.']);
        }

        return $this->reply(201, ['path' => ContentImages::PREFIX . $filename]);
    }

    /**
     * Every response carries the next CSRF token, since this request consumed the old one.
     *
     * @param array<string, string> $body
     */
    private function reply(int $status, array $body): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($body + ['csrf' => csrf_hash()]);
    }
}
