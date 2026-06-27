<?php

declare(strict_types=1);

namespace App\Exceptions;
use RuntimeException;
class StaffCannotPurchaseException extends RuntimeException
{
    public function __construct() { parent::__construct('Tài khoản quản trị không thể mua hàng. Vui lòng dùng tài khoản khách hàng.'); }
}
