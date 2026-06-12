<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class InvalidOrderTransitionException extends RuntimeException
{
    public function __construct(string $from, string $to)
    {
        parent::__construct("Không thể chuyển từ {$from} sang {$to}.");
    }
}
