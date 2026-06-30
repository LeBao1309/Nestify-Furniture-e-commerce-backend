<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ai\VertexClient;
use App\Services\Ai\VertexTokenProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VertexClientTest extends TestCase
{
    private function client(): VertexClient
    {
        config()->set('services.vertex.project_id', 'proj-1');
        config()->set('services.vertex.location', 'asia-southeast1');
        config()->set('services.vertex.embed_model', 'gemini-embedding-001');

        $token = new class implements VertexTokenProvider {
            public function getToken(): string { return 'tok'; }
        };

        return new VertexClient($token);
    }

    public function test_embed_calls_predict_and_returns_vector(): void
    {
        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => [0.1, 0.2, 0.3]]]]], 200),
        ]);

        $vector = $this->client()->embed('ghế sofa', 1536, 'RETRIEVAL_DOCUMENT');

        $this->assertSame([0.1, 0.2, 0.3], $vector);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'asia-southeast1-aiplatform.googleapis.com')
                && str_contains($request->url(), 'projects/proj-1/locations/asia-southeast1')
                && str_ends_with($request->url(), 'gemini-embedding-001:predict')
                && $request->hasHeader('Authorization', 'Bearer tok')
                && $request['instances'][0]['task_type'] === 'RETRIEVAL_DOCUMENT'
                && $request['parameters']['outputDimensionality'] === 1536;
        });
    }

    public function test_generate_content_posts_payload_and_returns_response(): void
    {
        Http::fake([
            '*:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'hi']]]]]], 200),
        ]);

        $response = $this->client()->generateContent('gemini-2.0-flash', ['contents' => []]);

        $this->assertSame('hi', $response->json('candidates.0.content.parts.0.text'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'gemini-2.0-flash:generateContent')
            && $request->hasHeader('Authorization', 'Bearer tok'));
    }
}
