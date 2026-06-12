<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class PaymentNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Không tìm thấy giao dịch thanh toán cho đơn hàng này.');
    }
}
