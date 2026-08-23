<?php

namespace App\Exceptions;

use RuntimeException;

class FlashSaleUnavailableException extends RuntimeException
{
    public function __construct(public readonly int $variantId)
    {
        parent::__construct('Suất Flash Sale đã thay đổi. Vui lòng cập nhật giỏ hàng và thử lại.');
    }
}
