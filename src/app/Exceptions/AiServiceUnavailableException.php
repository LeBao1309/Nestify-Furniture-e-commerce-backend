<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class AiServiceUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Dịch vụ trợ lý AI tạm thời không khả dụng. Vui lòng thử lại sau.');
    }
}
