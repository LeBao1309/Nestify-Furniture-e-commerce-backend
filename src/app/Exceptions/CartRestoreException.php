<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class CartRestoreException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }
}
