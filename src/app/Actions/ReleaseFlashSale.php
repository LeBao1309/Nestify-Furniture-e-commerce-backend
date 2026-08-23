<?php

namespace App\Actions;

use App\Models\FlashSaleAllocation;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class ReleaseFlashSale
{
    public function execute(int $orderId, int $variantId): void
    {
        DB::transaction(function () use ($orderId, $variantId) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            $allocation = FlashSaleAllocation::query()
                ->where('order_id', $orderId)
                ->where('variant_id', $variantId)
                ->lockForUpdate()
                ->first();

            if (! $allocation || $allocation->status === 'released') {
                return;
            }

            $variant->update([
                'flash_sale_reserved_quantity' => max(0, (int) $variant->flash_sale_reserved_quantity - $allocation->quantity),
            ]);
            $allocation->update(['status' => 'released', 'released_at' => now()]);
        });
    }
}
