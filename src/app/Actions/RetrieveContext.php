<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RetrieveContext
{
    /**
     * Distance threshold below which a chunk is considered relevant (cosine distance).
     */
    private const DISTANCE_THRESHOLD = 0.4;

    /**
     * @param  float[]  $queryEmbedding
     */
    public function execute(array $queryEmbedding, int $limit = 5): Collection
    {
        if (DB::getDriverName() !== 'pgsql' || $queryEmbedding === []) {
            return collect();
        }

        $vector = '['.implode(',', $queryEmbedding).']';

        return collect(DB::select('
            SELECT entity_type, entity_id, content,
                   1 - (embedding <=> ?::vector) AS similarity
            FROM embeddings
            WHERE embedding IS NOT NULL
              AND embedding <=> ?::vector < ?
            ORDER BY embedding <=> ?::vector
            LIMIT ?
        ', [$vector, $vector, self::DISTANCE_THRESHOLD, $vector, $limit]));
    }
}
