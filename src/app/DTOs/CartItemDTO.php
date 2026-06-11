<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Http\Requests\Cart\AddCartItemRequest;

final readonly class CartItemDTO
{
    public function __construct(
        public int $variantId,
        public int $quantity,
    ) {}

    public static function fromRequest(AddCartItemRequest $request): self
    {
        return new self(
            variantId: (int) $request->validated('variant_id'),
            quantity: (int) $request->validated('quantity'),
        );
    }
}
