<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Payment details failed verification (bad signature, wrong order, tampered
 * data). Nothing was recorded against the order. The message is safe to show.
 */
class PaymentVerificationException extends RuntimeException
{
}
