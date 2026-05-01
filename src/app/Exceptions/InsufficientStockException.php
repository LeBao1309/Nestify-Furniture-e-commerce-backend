<?php
namespace App\Exceptions;
use RuntimeException;
class InsufficientStockException extends RuntimeException
{
    public function __construct(
        private readonly int $variantId,
        private readonly int $requested,
        private readonly int $available,
    ) {
        parent::__construct('Sản phẩm không đủ số lượng trong kho.');
    }

    public function details(): array
    {
        return ['variant_id' => $this->variantId, 'requested' => $this->requested, 'available' => $this->available];
    }
}
