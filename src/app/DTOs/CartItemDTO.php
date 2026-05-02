<?php
namespace App\DTOs;
final readonly class CartItemDTO
{
    public function __construct(
        public int $variantId,
        public int $quantity,
    ) {}
}
