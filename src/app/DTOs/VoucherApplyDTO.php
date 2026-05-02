<?php
namespace App\DTOs;
final readonly class VoucherApplyDTO
{
    public function __construct(
        public string $code,
        public float  $subtotal,
    ) {}
}
