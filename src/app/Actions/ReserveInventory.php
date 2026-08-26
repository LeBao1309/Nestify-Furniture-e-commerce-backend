<?php
namespace App\Actions;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InactiveVariantException;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class ReserveInventory
{
    use RecordsStockMovement;

    public function execute(int $variantId, int $quantity, ?string $key = null, ?int $orderId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($variantId, $quantity, $key, $orderId, $reason) {
            $variant = ProductVariant::query()->lockForUpdate()->find($variantId);
            if ($this->alreadyApplied($variantId, $key)) return;
            if ($variant && ! $variant->is_active) throw new InactiveVariantException;
            $available = $variant ? $variant->stock_quantity - $variant->reserved_quantity : 0;
            if (! $variant || $available < $quantity) throw new InsufficientStockException($variantId, $quantity, $available);
            $before = $variant->replicate(); $before->id = $variant->id;
            $variant->increment('reserved_quantity', $quantity); $variant->refresh();
            $this->recordMovement($before, $variant, 'reserve', $quantity, $key, $orderId, $reason);
        });
    }
}
