<?php

declare(strict_types=1);

namespace App\Actions;

use App\Exceptions\AiServiceUnavailableException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GenerateEmbedding
{
    public const MODEL = 'gemini-embedding-001';

    public const DIMENSIONS = 1536;

    /**
     * @return float[]
     */
    public function execute(string $text): array
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.config('services.gemini.api_key'),
        ])
            ->timeout(15)
            ->post(config('services.gemini.base_url').'/models/'.self::MODEL.':embedContent', [
                'content' => [
                    'parts' => [['text' => $text]],
                ],
                'outputDimensionality' => self::DIMENSIONS,
            ]);

        if ($response->failed()) {
            Log::error('[AI] GenerateEmbedding request failed', [
                'status'  => $response->status(),
                'message' => $response->json('error.message'),
            ]);

            throw new AiServiceUnavailableException();
        }

        return $response->json('embedding.values') ?? [];
    }
}
