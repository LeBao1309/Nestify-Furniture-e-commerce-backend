<?php
declare(strict_types=1);

namespace App\Exceptions;
use Exception;

final class InvalidCredentialsException extends Exception
{
    public function __construct()
    {
        parent::__construct('Email hoặc mật khẩu không đúng.');
    }
}
