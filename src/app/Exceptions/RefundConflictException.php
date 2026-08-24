<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class RefundConflictException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'REFUND_CONFLICT')
    {
        parent::__construct($message);
    }
}
