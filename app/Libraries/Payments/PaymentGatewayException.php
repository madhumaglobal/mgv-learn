<?php

namespace App\Libraries\Payments;

use RuntimeException;

/**
 * A gateway call failed (network error, rejected request, unexpected response).
 * Messages are safe to log; they never include credentials.
 */
class PaymentGatewayException extends RuntimeException
{
}
