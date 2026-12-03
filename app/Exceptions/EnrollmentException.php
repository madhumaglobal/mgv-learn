<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An enrollment was refused by a business rule.
 * The message is safe to show to the user.
 */
class EnrollmentException extends RuntimeException
{
}
