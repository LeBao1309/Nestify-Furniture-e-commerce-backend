<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\GenerateEmbedding;
use App\Actions\RetrieveContext;
use App\Exceptions\AiServiceUnavailableException;
use App\Exceptions\AiTokenBudgetExceededException;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\VertexClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ChatbotService
{
    private const MINUTE_LIMIT = 10;

    private const DAILY_LIMIT = 50;

    private const NO_CONTEXT_REPLY = 'Tôi không có thông tin này.';

    public function __construct(
        private readonly GenerateEmbedding $generateEmbedding,
        private readonly RetrieveContext $retrieveContext,
        private readonly VertexClient $vertex,
    ) {}

    public function chat(string $message, User $user): array
    {
        Log::info('[AI] chat', ['user_id' => $user->id]);

        // Increment up front so concurrent requests are gated atomically, but refund
        // the use if the AI provider itself fails — a failed request shouldn't burn
        // the user's quota.
        $this->checkBudget($user);

        try {
            $embedding = $this->generateEmbedding->execute($message, 'RETRIEVAL_QUERY');
            $contexts = $this->retrieveContext->execute($embedding);

            if ($contexts->isEmpty()) {
                return [
                    'reply' => self::NO_CONTEXT_REPLY,
                    'sources' => [],
                ];
            }

            $contextText = $contexts->map(fn ($c) => $c->content)->implode("\n---\n");

            return [
                'reply' => $this->generateReply($message, $contextText),
                'sources' => $this->buildSources($contexts),
            ];
        } catch (AiServiceUnavailableException $e) {
            $this->refundBudget($user);
            throw $e;
        }
    }

    private function refundBudget(User $user): void
    {
        Cache::decrement("ai_chat:{$user->id}:m:".now()->format('YmdHi'));
        Cache::decrement("ai_chat:{$user->id}:d:".now()->format('Ymd'));
    }

    private function generateReply(string $message, string $contextText): string
    {
        $systemInstruction = 'Bạn là trợ lý tư vấn nội thất. Chỉ trả lời dựa trên thông tin sản phẩm được cung cấp. '
            ."Nếu không có thông tin, trả lời: '".self::NO_CONTEXT_REPLY."'\n\nSản phẩm:\n{$contextText}";

        $response = $this->vertex->generateContent(config('services.vertex.chat_model'), [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $message]]],
            ],
            'generationConfig' => [
                // gemini-2.5-flash bills "thinking" tokens against maxOutputTokens; left
                // on they starve the reply (empty text → fallback). Q&A over supplied
                // context needs no deep reasoning, so disable thinking and give the
                // answer room. Same fix as ProductDescriptionGenerator.
                'thinkingConfig' => ['thinkingBudget' => 0],
                'maxOutputTokens' => 1024,
            ],
        ]);

        if ($response->failed()) {
            Log::error('[AI] chat completion request failed', [
                'status'  => $response->status(),
                'message' => $response->json('error.message'),
            ]);

            throw new AiServiceUnavailableException;
        }

        return $response->json('candidates.0.content.parts.0.text') ?? self::NO_CONTEXT_REPLY;
    }

    private function buildSources(Collection $contexts): array
    {
        $sources = $contexts->map(fn ($c) => [
            'entity_type' => $c->entity_type,
            'entity_id' => (int) $c->entity_id,
        ])->unique()->values();

        $productIds = $sources->where('entity_type', 'product')->pluck('entity_id')->all();
        $products = Product::whereIn('id', $productIds)->get(['id', 'name', 'slug'])->keyBy('id');

        return $sources->map(function (array $source) use ($products) {
            if ($source['entity_type'] === 'product') {
                $product = $products->get($source['entity_id']);
                $source['product_name'] = $product?->name;
                $source['product_slug'] = $product?->slug;
            }

            return $source;
        })->values()->all();
    }

    private function checkBudget(User $user): void
    {
        $minuteKey = "ai_chat:{$user->id}:m:".now()->format('YmdHi');
        Cache::add($minuteKey, 0, now()->addMinute());

        if (Cache::increment($minuteKey) > self::MINUTE_LIMIT) {
            Log::warning('[AI] chat per-minute budget exceeded', ['user_id' => $user->id]);

            throw new AiTokenBudgetExceededException;
        }

        $dailyKey = "ai_chat:{$user->id}:d:".now()->format('Ymd');
        Cache::add($dailyKey, 0, now()->endOfDay());

        if (Cache::increment($dailyKey) > self::DAILY_LIMIT) {
            Log::warning('[AI] chat daily budget exceeded', ['user_id' => $user->id]);

            throw new AiTokenBudgetExceededException;
        }
    }
}
