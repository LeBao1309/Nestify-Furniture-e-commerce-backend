<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class InactiveVariantException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Phiên bản sản phẩm đã dừng bán.');
    }
}
