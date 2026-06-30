<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiServiceUnavailableException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VertexClient
{
    public function __construct(private readonly VertexTokenProvider $tokenProvider) {}

    public function generateContent(string $model, array $payload, int $timeout = 30): Response
    {
        return Http::withToken($this->tokenProvider->getToken())
            ->timeout($timeout)
            ->post($this->baseUrl()."/{$model}:generateContent", $payload);
    }

    /**
     * @return float[]
     */
    public function embed(string $text, int $dimensions, string $taskType): array
    {
        $model = config('services.vertex.embed_model');

        $response = Http::withToken($this->tokenProvider->getToken())
            ->timeout(15)
            ->post($this->baseUrl()."/{$model}:predict", [
                'instances'  => [['content' => $text, 'task_type' => $taskType]],
                'parameters' => ['outputDimensionality' => $dimensions],
            ]);

        if ($response->failed()) {
            Log::error('[AI] vertex embed request failed', [
                'status'  => $response->status(),
                'message' => $response->json('error.message'),
            ]);

            throw new AiServiceUnavailableException;
        }

        return $response->json('predictions.0.embeddings.values') ?? [];
    }

    private function baseUrl(): string
    {
        $location = config('services.vertex.location');
        $project = config('services.vertex.project_id');

        return "https://{$location}-aiplatform.googleapis.com/v1/projects/{$project}/locations/{$location}/publishers/google/models";
    }
}
