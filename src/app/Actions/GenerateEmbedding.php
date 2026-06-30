<?php

declare(strict_types=1);

namespace App\Actions;

use App\Services\Ai\VertexClient;

class GenerateEmbedding
{
    public const MODEL = 'gemini-embedding-001';

    public const DIMENSIONS = 1536;

    public function __construct(private readonly VertexClient $vertex) {}

    /**
     * @return float[]
     */
    public function execute(string $text, string $taskType = 'RETRIEVAL_DOCUMENT'): array
    {
        return $this->vertex->embed($text, self::DIMENSIONS, $taskType);
    }
}
