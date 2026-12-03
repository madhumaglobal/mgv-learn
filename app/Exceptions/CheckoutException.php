<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Checkout could not start or continue because of a business rule.
 * The message is safe to show to the user.
 */
class CheckoutException extends RuntimeException
{
}
