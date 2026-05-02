<?php
namespace App\Observers;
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
}
