<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Actions\GenerateEmbedding;
use App\Actions\ProcessOutboxEvents;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProcessOutboxEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_product_outbox_event_creates_embedding(): void
    {
        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, GenerateEmbedding::DIMENSIONS, 0.01)]]]], 200),
        ]);

        $product = Product::factory()->create();

        $this->assertDatabaseHas('outbox_events', [
            'entity_type' => 'product',
            'entity_id'   => $product->id,
            'status'      => 'pending',
        ]);

        app(ProcessOutboxEvents::class)->execute();

        $this->assertDatabaseHas('outbox_events', [
            'entity_type' => 'product',
            'entity_id'   => $product->id,
            'status'      => 'processed',
        ]);

        $this->assertDatabaseHas('embeddings', [
            'entity_type'   => 'product',
            'entity_id'     => $product->id,
            'chunk_index'   => 0,
            'model_version' => GenerateEmbedding::MODEL,
        ]);
    }

    public function test_outbox_event_marked_failed_when_gemini_unavailable(): void
    {
        Http::fake([
            '*:predict' => Http::response(['error' => ['message' => 'invalid api key']], 500),
        ]);

        $product = Product::factory()->create();

        app(ProcessOutboxEvents::class)->execute();

        $this->assertDatabaseHas('outbox_events', [
            'entity_type' => 'product',
            'entity_id'   => $product->id,
            'status'      => 'failed',
            'attempts'    => 1,
        ]);

        $this->assertDatabaseMissing('embeddings', [
            'entity_type' => 'product',
            'entity_id'   => $product->id,
        ]);
    }

    public function test_processed_event_is_not_reprocessed_on_next_run(): void
    {
        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, GenerateEmbedding::DIMENSIONS, 0.01)]]]], 200),
        ]);

        Product::factory()->create();

        app(ProcessOutboxEvents::class)->execute();
        app(ProcessOutboxEvents::class)->execute();

        Http::assertSentCount(1);
    }
}
