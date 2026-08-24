<?php
namespace App\Actions;
use App\Exceptions\InventoryInvariantException;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class ReleaseInventory
{
    use RecordsStockMovement;

    public function execute(int $variantId, int $quantity, ?string $key = null, ?int $orderId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($variantId, $quantity, $key, $orderId, $reason) {
            if ($this->alreadyApplied($variantId, $key)) return;
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variantId);
            if ($variant->reserved_quantity < $quantity) {
                throw new InventoryInvariantException("Variant {$variantId} cannot release {$quantity}; reserved={$variant->reserved_quantity}.");
            }
            $before = $variant->replicate(); $before->id = $variant->id;
            $variant->update(['reserved_quantity' => $variant->reserved_quantity - $quantity]);
            $this->recordMovement($before, $variant->fresh(), 'release', -$quantity, $key, $orderId, $reason);
        });
    }
}
