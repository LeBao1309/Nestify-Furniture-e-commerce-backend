<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class DuplicateIdempotencyKeyException extends RuntimeException
{
    public function __construct(public readonly int $orderId)
    {
        parent::__construct('Khóa chống trùng đã được dùng cho một yêu cầu đặt hàng khác.');
    }
}
