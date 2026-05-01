<?php
namespace App\Exceptions;
use RuntimeException;
class OrderAlreadyPaidException extends RuntimeException
{
    public function __construct() { parent::__construct('Đơn hàng đã được thanh toán.'); }
}
