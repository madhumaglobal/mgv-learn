<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A release could not be installed. The message is safe to show to an admin.
 */
class UpdateException extends RuntimeException
{
}
