<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\OutboxEvent;
use App\Enums\EventType;
use Illuminate\Support\Facades\Log;

class ProductObserver
{
    public function created(Product $product): void
    {
        OutboxEvent::create([
            'entity_type' => 'product',
            'entity_id'   => $product->id,
            'event_type'  => EventType::Created->value,
        ]);

        Log::info('ProductObserver: outbox event created for new product', [
            'product_id' => $product->id,
        ]);
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged(['name', 'description', 'attributes'])) {
            OutboxEvent::create([
                'entity_type' => 'product',
                'entity_id'   => $product->id,
                'event_type'  => EventType::Updated->value,
            ]);

            Log::info('ProductObserver: outbox event created for product update', [
                'product_id'     => $product->id,
                'changed_fields' => $product->getChanges(),
            ]);
        }
    }
}
