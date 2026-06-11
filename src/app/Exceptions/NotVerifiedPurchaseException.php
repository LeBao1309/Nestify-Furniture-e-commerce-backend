<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class NotVerifiedPurchaseException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Bạn cần mua và nhận sản phẩm này trước khi đánh giá.');
    }
}
