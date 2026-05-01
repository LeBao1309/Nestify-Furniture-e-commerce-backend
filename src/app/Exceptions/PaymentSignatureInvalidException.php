<?php
namespace App\Exceptions;
use RuntimeException;
class PaymentSignatureInvalidException extends RuntimeException
{
    public function __construct() { parent::__construct('Chữ ký webhook không hợp lệ.'); }
}
