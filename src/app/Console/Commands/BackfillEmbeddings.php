<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EventType;
use App\Models\OutboxEvent;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Console\Command;

class BackfillEmbeddings extends Command
{
    protected $signature = 'ai:backfill-embeddings';

    protected $description = 'Enqueue outbox events to (re)generate embeddings for active products and approved reviews.';

    public function handle(): int
    {
        $products = 0;
        Product::query()->active()->select('id')->chunkById(200, function ($chunk) use (&$products) {
            foreach ($chunk as $product) {
                OutboxEvent::create([
                    'entity_type' => 'product',
                    'entity_id'   => $product->id,
                    'event_type'  => EventType::Updated->value,
                ]);
                $products++;
            }
        });

        $reviews = 0;
        Review::query()->where('status', 'approved')->select('id')->chunkById(200, function ($chunk) use (&$reviews) {
            foreach ($chunk as $review) {
                OutboxEvent::create([
                    'entity_type' => 'review',
                    'entity_id'   => $review->id,
                    'event_type'  => EventType::Updated->value,
                ]);
                $reviews++;
            }
        });

        $this->info("Enqueued {$products} product(s) and {$reviews} review(s) for embedding. The scheduler will process them.");

        return self::SUCCESS;
    }
}
