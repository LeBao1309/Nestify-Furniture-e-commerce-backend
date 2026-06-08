<?php
declare(strict_types=1);

namespace App\Exceptions;

use Exception;

final class AccountArchivedException extends Exception
{
    public function __construct()
    {
        parent::__construct('Tài khoản đã bị vô hiệu hóa.');
    }
}
