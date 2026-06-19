<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Actions\GenerateEmbedding;
use App\Actions\RetrieveContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Real integration test for the RAG retrieval step against pgvector — the piece
 * ChatTest mocks. Cosine distance ranking + the relevance threshold are exercised
 * with actual `embedding <=> ?::vector` SQL. Skips on sqlite (no vector type), so
 * run it with the Postgres test service up:
 *   docker compose ... run -e DB_CONNECTION=pgsql -e DB_HOST=db -e DB_DATABASE=furniture \
 *     -e DB_USERNAME=furniture -e DB_PASSWORD=secret app artisan test --filter=RetrieveContextTest
 */
class RetrieveContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('RetrieveContext requires Postgres + pgvector.');
        }
    }

    /** @param float[] $vec */
    private function insertEmbedding(int $entityId, string $content, array $vec): void
    {
        DB::insert(
            'INSERT INTO embeddings (entity_type, entity_id, chunk_index, content, model_version, embedding, created_at, updated_at)
             VALUES (?, ?, 0, ?, ?, ?::vector, now(), now())',
            ['product', $entityId, $content, GenerateEmbedding::MODEL, '['.implode(',', $vec).']']
        );
    }

    /** A unit basis vector in 1536-dim space with `1` at the given axis. */
    private function axis(int $i): array
    {
        $v = array_fill(0, GenerateEmbedding::DIMENSIONS, 0.0);
        $v[$i] = 1.0;

        return $v;
    }

    public function test_returns_only_relevant_chunks_ordered_by_similarity(): void
    {
        $query = $this->axis(0);                 // direction e0

        $near = $this->axis(0);                  // cosine 1.0 → distance 0.0  (relevant, ranked 1st)
        $mid  = $this->axis(0);
        $mid[1] = 1.0;                           // [1,1,0..] cosine ~0.707 → distance ~0.293 (relevant)
        $far  = $this->axis(1);                  // orthogonal → cosine 0 → distance 1.0 (excluded by 0.4 threshold)

        $this->insertEmbedding(1, 'Ghế sofa da thật', $near);
        $this->insertEmbedding(2, 'Ghế sofa nỉ', $mid);
        $this->insertEmbedding(3, 'Tủ lạnh inverter', $far);

        $results = app(RetrieveContext::class)->execute($query, 5);

        $ids = $results->pluck('entity_id')->all();

        $this->assertSame([1, 2], $ids, 'Only the two relevant chunks, nearest first');
        $this->assertGreaterThan($results[1]->similarity, $results[0]->similarity);
    }

    public function test_returns_empty_when_nothing_within_threshold(): void
    {
        $this->insertEmbedding(3, 'Tủ lạnh inverter', $this->axis(1));

        $results = app(RetrieveContext::class)->execute($this->axis(0), 5);

        $this->assertTrue($results->isEmpty());
    }

    public function test_returns_empty_for_empty_query_embedding(): void
    {
        $this->insertEmbedding(1, 'Ghế sofa', $this->axis(0));

        $this->assertTrue(app(RetrieveContext::class)->execute([], 5)->isEmpty());
    }
}
