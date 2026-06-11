<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class GatewayUnavailableException extends RuntimeException
{
    public function __construct(string $gateway)
    {
        parent::__construct("Cổng thanh toán {$gateway} tạm thời không khả dụng.");
    }
}
