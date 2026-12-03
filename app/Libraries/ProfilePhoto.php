<?php

namespace App\Libraries;

use App\Exceptions\UploadException;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Uploads;

/**
 * Applies an optional profile photo upload or removal for the signed-in user.
 */
class ProfilePhoto
{
    /**
     * Sentinel: the form did not include a new photo or a removal.
     */
    public const UNCHANGED = "\0";

    /**
     * @param array<string, mixed> $user Current user row, including any stored avatar filename
     *
     * @return string|null Stored filename, null when the photo was removed, or self::UNCHANGED
     *
     * @throws UploadException
     */
    public function resolve(IncomingRequest $request, array $user): ?string
    {
        $file    = $request->getFile('avatar');
        $storage = service('uploadStorage');

        if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if ($file->getError() !== UPLOAD_ERR_OK) {
                $limit = UploadStorage::effectiveMaxKb(config(Uploads::class)->avatarMaxKb);

                throw new UploadException(UploadStorage::describeError($file, 'profile photo', $limit));
            }

            $stored = $storage->storeAvatar($file);
            $storage->delete(UploadStorage::AVATARS, isset($user['avatar']) ? (string) $user['avatar'] : null);

            return $stored;
        }

        if ($request->getPost('remove_avatar') === '1' && ! empty($user['avatar'])) {
            $storage->delete(UploadStorage::AVATARS, (string) $user['avatar']);

            return null;
        }

        return self::UNCHANGED;
    }
}
