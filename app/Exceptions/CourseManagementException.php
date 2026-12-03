<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A course management action was refused by a business rule.
 * The message is safe to show to the user.
 */
class CourseManagementException extends RuntimeException
{
}
