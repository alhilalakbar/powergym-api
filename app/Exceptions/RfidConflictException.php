<?php

namespace App\Exceptions;

use RuntimeException;

class RfidConflictException extends RuntimeException
{
    public function __construct(string $message, private readonly ?string $reason = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function reason(): ?string
    {
        return $this->reason;
    }
}
