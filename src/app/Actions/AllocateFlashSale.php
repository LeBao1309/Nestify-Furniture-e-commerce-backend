<?php

namespace App\Actions;

use App\Exceptions\FlashSaleUnavailableException;
use App\Models\FlashSaleAllocation;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class AllocateFlashSale
{
    public function execute(int $orderId, int $variantId, int $quantity, string $unitPrice): void
    {
        DB::transaction(function () use ($orderId, $variantId, $quantity, $unitPrice) {
            if (FlashSaleAllocation::where('order_id', $orderId)->where('variant_id', $variantId)->exists()) {
                return;
            }

            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            if (! $variant->flash_sale_enabled) {
                return;
            }

            $remaining = max(0, (int) $variant->flash_sale_stock - (int) $variant->flash_sale_reserved_quantity);
            $active = $variant->sale_price !== null
                && ($variant->sale_starts_at === null || $variant->sale_starts_at->isPast())
                && ($variant->sale_ends_at === null || $variant->sale_ends_at->isFuture());
            $withinLimit = $variant->flash_sale_limit_per_order === null || $quantity <= $variant->flash_sale_limit_per_order;

            // Once the flash quota/window is over, the variant remains purchasable
            // at its regular price. A stale flash-price snapshot must still fail.
            if (bccomp($unitPrice, (string) $variant->price, 2) === 0 && (! $active || $remaining === 0)) {
                return;
            }

            if (! $active || ! $withinLimit || $remaining < $quantity || bccomp($unitPrice, (string) $variant->sale_price, 2) !== 0) {
                throw new FlashSaleUnavailableException($variantId);
            }

            FlashSaleAllocation::create([
                'order_id' => $orderId,
                'variant_id' => $variantId,
                'quantity' => $quantity,
                'status' => 'allocated',
            ]);
            $variant->increment('flash_sale_reserved_quantity', $quantity);
        });
    }
}
