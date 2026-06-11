<?php

declare(strict_types=1);

namespace App\Exceptions;
use RuntimeException;
class VoucherExhaustedException extends RuntimeException
{
    public function __construct() { parent::__construct('Mã giảm giá đã hết lượt sử dụng.'); }
}
