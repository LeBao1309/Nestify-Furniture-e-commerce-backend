<?php
namespace App\DTOs;
final readonly class EmbeddingChunkDTO
{
    public function __construct(
        public string $entityType,
        public int    $entityId,
        public int    $chunkIndex,
        public string $content,
        public array  $vector,
        public string $modelVersion,
    ) {}
}
