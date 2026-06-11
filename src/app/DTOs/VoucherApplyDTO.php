<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class VoucherApplyDTO
{
    public function __construct(
        public string $code,
        public string $subtotal,
    ) {}
}
