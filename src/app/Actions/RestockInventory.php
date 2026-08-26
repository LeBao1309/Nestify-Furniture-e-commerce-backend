<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * Return sold goods to physical stock when a PAID order is cancelled/refunded.
 *
 * A paid order has already had its stock committed (stock_quantity decremented,
 * reservation cleared by {@see CommitInventory}). Cancelling it must add the units
 * back to stock_quantity — unlike {@see ReleaseInventory}, which only unwinds a
 * still-held reservation on a never-paid order. Atomic single-statement UPDATE.
 */
class RestockInventory
{
    use RecordsStockMovement;

    public function execute(int $variantId, int $quantity, ?string $key = null, ?int $orderId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($variantId, $quantity, $key, $orderId, $reason) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            if ($this->alreadyApplied($variantId, $key)) return;
            $before = $variant->replicate(); $before->id = $variant->id;
            $variant->increment('stock_quantity', $quantity); $variant->refresh();
            $this->recordMovement($before, $variant, 'restock', $quantity, $key, $orderId, $reason);
        });
    }
}
