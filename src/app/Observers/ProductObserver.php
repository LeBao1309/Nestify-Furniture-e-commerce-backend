<?php
namespace App\Observers;
use App\Models\Product;
use App\Models\OutboxEvent;
use App\Enums\EventType;

class ProductObserver
{
    public function updated(Product $product): void
    {
        if ($product->wasChanged(['name', 'description', 'attributes'])) {
            OutboxEvent::create([
                'entity_type' => 'product',
                'entity_id'   => $product->id,
                'event_type'  => EventType::Updated->value,
            ]);
        }
    }
}
