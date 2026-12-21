<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * User-facing error while signing in to Madhuma Global or managing Support tickets.
 */
class VendorSupportException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $httpStatus = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function isUnauthorized(): bool
    {
        return $this->httpStatus === 401;
    }
}
