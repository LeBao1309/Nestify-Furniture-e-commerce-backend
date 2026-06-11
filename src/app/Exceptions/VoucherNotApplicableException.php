<?php

declare(strict_types=1);

namespace App\Exceptions;
use RuntimeException;
class VoucherNotApplicableException extends RuntimeException
{
    public function __construct(string $reason = 'Mã giảm giá không áp dụng được.')
    { parent::__construct($reason); }
}
