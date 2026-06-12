<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class ForbiddenException extends RuntimeException
{
    public function __construct(string $message = 'Bạn không có quyền truy cập tài nguyên này.')
    {
        parent::__construct($message);
    }
}
