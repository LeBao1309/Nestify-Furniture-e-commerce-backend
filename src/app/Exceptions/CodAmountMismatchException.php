<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class CodAmountMismatchException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Số tiền COD thu được phải khớp chính xác tổng tiền đơn hàng.');
    }
}
