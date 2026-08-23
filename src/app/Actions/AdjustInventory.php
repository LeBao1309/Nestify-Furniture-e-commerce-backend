<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdjustInventory
{
    use RecordsStockMovement;

    public function execute(
        int $variantId,
        int $quantityDelta,
        string $operation,
        string $reason,
        string $idempotencyKey,
        ?string $reference = null,
    ): ProductVariant {
        return DB::transaction(function () use ($variantId, $quantityDelta, $operation, $reason, $idempotencyKey, $reference) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            if ($this->alreadyApplied($variantId, $idempotencyKey)) {
                return $variant;
            }

            $expectsIncrease = in_array($operation, ['stock_in', 'inventory_gain'], true);
            if (($expectsIncrease && $quantityDelta < 0) || (! $expectsIncrease && $quantityDelta > 0)) {
                throw ValidationException::withMessages([
                    'quantity_delta' => 'Chiều tăng/giảm của số lượng không khớp với nghiệp vụ kho.',
                ]);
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
            $this->recordMovement($before, $variant, $operation, $quantityDelta, $idempotencyKey, null, $reason, $reference);
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'inventory.adjusted',
                'entity_type' => 'product_variant',
                'entity_id' => $variant->id,
                'old_values' => ['stock_quantity' => $before->stock_quantity, 'reserved_quantity' => $before->reserved_quantity],
                'new_values' => [
                    'operation' => $operation,
                    'quantity_delta' => $quantityDelta,
                    'stock_quantity' => $variant->stock_quantity,
                    'reserved_quantity' => $variant->reserved_quantity,
                    'reference' => $reference,
                    'reason' => $reason,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $variant;
        });
    }
}
