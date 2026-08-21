<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdjustInventory
{
    use RecordsStockMovement;

    public function execute(int $variantId, int $quantityDelta, string $reason, string $idempotencyKey): ProductVariant
    {
        return DB::transaction(function () use ($variantId, $quantityDelta, $reason, $idempotencyKey) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            if ($this->alreadyApplied($variantId, $idempotencyKey)) {
                return $variant;
            }

            $stockAfter = $variant->stock_quantity + $quantityDelta;
            if ($stockAfter < $variant->reserved_quantity) {
                throw ValidationException::withMessages([
                    'quantity_delta' => 'Tồn sau điều chỉnh không được thấp hơn số lượng đang giữ cho đơn hàng.',
                ]);
            }

            $before = $variant->replicate();
            $before->id = $variant->id;
            $variant->update(['stock_quantity' => $stockAfter]);
            $variant->refresh();
            $this->recordMovement($before, $variant, 'adjustment', $quantityDelta, $idempotencyKey, null, $reason);

            return $variant;
        });
    }
}
