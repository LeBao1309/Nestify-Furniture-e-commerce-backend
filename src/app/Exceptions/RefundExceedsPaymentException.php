<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class RefundExceedsPaymentException extends RuntimeException
{
    public function __construct(float $requested, float $remaining)
    {
        parent::__construct("Số tiền hoàn ({$requested}) vượt quá số tiền còn lại có thể hoàn ({$remaining}).");
    }
}
