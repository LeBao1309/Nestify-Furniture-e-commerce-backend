<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\OutboxEventStatus;
use App\Models\OutboxEvent;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackfillEmbeddingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_enqueues_a_pending_outbox_event_for_each_active_product(): void
    {
        $active = Product::withoutEvents(fn () => Product::factory()->create(['status' => 'active']));
        Product::withoutEvents(fn () => Product::factory()->create(['status' => 'archived']));

        $this->artisan('ai:backfill-embeddings')->assertSuccessful();

        $this->assertDatabaseHas('outbox_events', [
            'entity_type' => 'product',
            'entity_id'   => $active->id,
            'status'      => OutboxEventStatus::Pending->value,
        ]);
        // archived product is not enqueued
        $this->assertSame(1, OutboxEvent::where('entity_type', 'product')->count());
    }
}
