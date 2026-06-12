<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class AiTokenBudgetExceededException extends RuntimeException
{
    public function __construct(string $message = 'Bạn đã dùng hết lượt chat hôm nay.')
    {
        parent::__construct($message);
    }
}
