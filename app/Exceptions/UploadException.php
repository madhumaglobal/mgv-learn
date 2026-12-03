<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An uploaded file was rejected. The message is safe to show to the user.
 */
class UploadException extends RuntimeException
{
}
