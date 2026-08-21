<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * Commit a previously-reserved quantity once payment succeeds: the goods leave
 * stock for good, so we decrement BOTH stock_quantity (physical on-hand) and
 * reserved_quantity (the hold placed at checkout). Without this, reserved_quantity
 * would grow forever for paid orders and available_stock (stock - reserved) would
 * shrink to zero, falsely marking products out of stock.
 *
 * Clamped with GREATEST/CASE so a malformed state can never push either column
 * negative. Atomic single-statement UPDATE → safe under concurrency.
 */
class CommitInventory
{
    use RecordsStockMovement;

    public function execute(int $variantId, int $quantity, ?string $key = null, ?int $orderId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($variantId, $quantity, $key, $orderId, $reason) {
            if ($this->alreadyApplied($variantId, $key)) return;
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            $before = $variant->replicate(); $before->id = $variant->id;
            $variant->update([
                'stock_quantity' => max(0, $variant->stock_quantity - $quantity),
                'reserved_quantity' => max(0, $variant->reserved_quantity - $quantity),
            ]);
            $this->recordMovement($before, $variant->fresh(), 'sale', -$quantity, $key, $orderId, $reason);
        });
    }
}
