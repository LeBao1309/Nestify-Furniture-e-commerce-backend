<?php
namespace App\Observers;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Events\VariantRestocked;

class ProductVariantObserver
{
    public function updated(ProductVariant $variant): void
    {
        if ($variant->wasChanged('stock_quantity')) {
            $wasZero = ($variant->getOriginal('stock_quantity') - $variant->getOriginal('reserved_quantity')) <= 0;
            $nowPositive = ($variant->stock_quantity - $variant->reserved_quantity) > 0;
            if ($wasZero && $nowPositive) {
                VariantRestocked::dispatch($variant);
            }
        }
    }

    /** Keep products.min_price in sync after any create/update (price or is_active may change). */
    public function saved(ProductVariant $variant): void
    {
        $this->syncMinPrice($variant->product_id);
    }

    /** Recompute after a variant is removed so it no longer counts toward the minimum. */
    public function deleted(ProductVariant $variant): void
    {
        $this->syncMinPrice($variant->product_id);
    }

    private function syncMinPrice(?int $productId): void
    {
        if ($productId === null) {
            return;
        }
        Product::find($productId)?->refreshMinPrice();
    }
}
