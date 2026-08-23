<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ProductVariant;
use App\Models\StockMovement;

trait RecordsStockMovement
{
    private function alreadyApplied(int $variantId, ?string $key): bool
    {
        return $key !== null && StockMovement::query()
            ->where('variant_id', $variantId)->where('idempotency_key', $key)->exists();
    }

    private function recordMovement(
        ProductVariant $before,
        ProductVariant $after,
        string $type,
        int $delta,
        ?string $key,
        ?int $orderId,
        ?string $reason,
        ?string $reference = null,
    ): void {
        StockMovement::create([
            'variant_id' => $before->id,
            'order_id' => $orderId,
            'actor_id' => auth()->id(),
            'type' => $type,
            'quantity_delta' => $delta,
            'stock_before' => $before->stock_quantity,
            'stock_after' => $after->stock_quantity,
            'reserved_before' => $before->reserved_quantity,
            'reserved_after' => $after->reserved_quantity,
            'reason' => $reason,
            'reference' => $reference,
            'idempotency_key' => $key ?? "runtime:{$type}:".bin2hex(random_bytes(16)),
        ]);
    }
}
