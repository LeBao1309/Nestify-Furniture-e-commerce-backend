<?php

declare(strict_types=1);

namespace App\Actions;

use App\Exceptions\InventoryInvariantException;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * Commit a previously-reserved quantity once payment succeeds: the goods leave
 * stock for good, so we decrement BOTH stock_quantity (physical on-hand) and
 * reserved_quantity (the hold placed at checkout). Without this, reserved_quantity
 * would grow forever for paid orders and available_stock (stock - reserved) would
 * shrink to zero, falsely marking products out of stock.
 *
 * The locked row must contain the reservation being committed. Impossible
 * starting states are surfaced instead of silently clamped.
 */
class CommitInventory
{
    use RecordsStockMovement;

    public function execute(int $variantId, int $quantity, ?string $key = null, ?int $orderId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($variantId, $quantity, $key, $orderId, $reason) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            // Re-check after the mutable row lock: a concurrent duplicate may have
            // committed its movement while this transaction waited for the variant.
            if ($this->alreadyApplied($variantId, $key)) return;
            if ($variant->reserved_quantity < $quantity || $variant->stock_quantity < $quantity) {
                throw new InventoryInvariantException("Variant {$variantId} cannot commit {$quantity}; stock={$variant->stock_quantity}, reserved={$variant->reserved_quantity}.");
            }
            $before = $variant->replicate(); $before->id = $variant->id;
            $variant->update([
                'stock_quantity' => $variant->stock_quantity - $quantity,
                'reserved_quantity' => $variant->reserved_quantity - $quantity,
            ]);
            $this->recordMovement($before, $variant->fresh(), 'sale', -$quantity, $key, $orderId, $reason);
        });
    }
}
