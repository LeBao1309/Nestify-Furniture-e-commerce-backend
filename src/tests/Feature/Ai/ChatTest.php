<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Actions\RetrieveContext;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private function fakeEmbedding(): void
    {
        Http::fake([
            '*:predict' => Http::response([
                'predictions' => [['embeddings' => ['values' => array_fill(0, 8, 0.01)]]],
            ], 200),
            '*generateContent*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Mình có thể giúp bạn phân tích cách bố trí.']]]]],
            ], 200),
        ]);
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_can_chat_without_an_account(): void
    {
        Http::fake();
        $this->postJson('/api/ai/chat', ['message' => '1 + 1 bằng mấy?'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['reply', 'sources']]);
        Http::assertNothingSent();
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_unverified_user_can_use_public_chat(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => '1 + 1 bằng mấy?'])
            ->assertOk();
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_chat_fails_without_message(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['message']]]]);
    }

    public function test_chat_fails_when_message_too_long(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => str_repeat('a', 1001)])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    // ─── Happy path ──────────────────────────────────────────────────────────

    public function test_chat_redirects_out_of_scope_question_without_calling_ai_or_returning_products(): void
    {
        $user = User::factory()->verified()->create();
        Http::fake();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => '1 + 1 bằng mấy?'])
            ->assertOk()
            ->assertJsonPath(
                'data.reply',
                'Mình là trợ lý mua sắm của Nestify nên chỉ hỗ trợ các câu hỏi về nội thất và sản phẩm của cửa hàng. Bạn muốn tìm món đồ nào cho không gian của mình?'
            )
            ->assertJsonPath('data.sources', []);

        Http::assertNothingSent();
        $this->assertNull(Cache::get("ai_chat:user:{$user->id}:m:".now()->format('YmdHi')));
        $this->assertNull(Cache::get("ai_chat:user:{$user->id}:d:".now()->format('Ymd')));
    }

    public function test_previous_nestify_question_does_not_make_a_new_arithmetic_question_in_scope(): void
    {
        $user = User::factory()->verified()->create();
        Http::fake();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'message' => '1 + 1 = ?',
                'history' => [
                    ['role' => 'user', 'text' => 'Nestify có bán đàn piano điện không?'],
                    ['role' => 'assistant', 'text' => 'Mình chưa tìm thấy dữ liệu sản phẩm phù hợp để xác nhận chi tiết này.'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath(
                'data.reply',
                'Mình là trợ lý mua sắm của Nestify nên chỉ hỗ trợ các câu hỏi về nội thất và sản phẩm của cửa hàng. Bạn muốn tìm món đồ nào cho không gian của mình?'
            )
            ->assertJsonPath('data.sources', []);

        Http::assertNothingSent();
    }

    public function test_chat_accepts_short_follow_up_when_recent_history_is_about_furniture(): void
    {
        $user = User::factory()->verified()->create();
        $this->fakeEmbedding();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'message' => 'Còn cái đó thì sao?',
                'history' => [
                    ['role' => 'user', 'text' => 'Sofa nào hợp phòng khách nhỏ?'],
                    ['role' => 'assistant', 'text' => 'Bạn nên ưu tiên sofa hai chỗ ngồi.'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.reply', 'Mình chưa tìm thấy dữ liệu sản phẩm phù hợp để xác nhận chi tiết này.');

        Http::assertSent(fn ($request) => str_contains($request->url(), ':predict'));
    }

    public function test_chat_does_not_call_completion_when_no_catalog_context_found(): void
    {
        $user = User::factory()->verified()->create();
        $this->fakeEmbedding();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'Sản phẩm nào bán chạy nhất?'])
            ->assertOk()
            ->assertJsonPath('data.reply', 'Mình chưa tìm thấy dữ liệu sản phẩm phù hợp để xác nhận chi tiết này.')
            ->assertJsonPath('data.sources', []);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'generateContent'));
    }

    public function test_chat_discards_semantically_near_but_lexically_unrelated_product_context(): void
    {
        $user = User::factory()->verified()->create();
        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, 8, 0.01)]]]], 200),
            '*generateContent*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Không bán piano nhưng bạn có thể xem các sản phẩm khác.']]]]],
            ], 200),
        ]);
        $this->mock(RetrieveContext::class, function ($mock) {
            $mock->shouldReceive('execute')->andReturn(collect([
                (object) ['entity_type' => 'product', 'entity_id' => 1, 'content' => 'Bàn Học Mầm Xanh bằng gỗ.', 'similarity' => 0.7],
                (object) ['entity_type' => 'product', 'entity_id' => 2, 'content' => 'Bệ Ngủ Hoàng Hôn cho phòng ngủ.', 'similarity' => 0.68],
                (object) ['entity_type' => 'product', 'entity_id' => 3, 'content' => 'Bàn Làm Việc Mộc An.', 'similarity' => 0.65],
            ]));
        });

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'Nestify có bán đàn piano điện không?'])
            ->assertOk()
            ->assertJsonPath('data.reply', 'Mình chưa tìm thấy dữ liệu sản phẩm phù hợp để xác nhận chi tiết này.')
            ->assertJsonPath('data.sources', []);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'generateContent'));
    }

    public function test_chat_returns_reply_and_sources_when_context_found(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create(['name' => 'IKEA Kallax', 'slug' => 'ikea-kallax']);

        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, 8, 0.01)]]]], 200),
            '*generateContent*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'IKEA Kallax có giá 2.500.000đ.']]]],
                ],
            ], 200),
        ]);

        $this->mock(RetrieveContext::class, function ($mock) use ($product) {
            $mock->shouldReceive('execute')->andReturn(collect([
                (object) [
                    'entity_type' => 'product',
                    'entity_id' => $product->id,
                    'content' => "{$product->name}. {$product->description}",
                    'similarity' => 0.9,
                ],
            ]));
        });

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'IKEA Kallax giá bao nhiêu?'])
            ->assertOk()
            ->assertJsonPath('data.reply', 'IKEA Kallax có giá 2.500.000đ.')
            ->assertJsonPath('data.sources.0.entity_type', 'product')
            ->assertJsonPath('data.sources.0.entity_id', $product->id)
            ->assertJsonPath('data.sources.0.product_name', 'IKEA Kallax')
            ->assertJsonPath('data.sources.0.product_slug', 'ikea-kallax')
            ->assertJsonPath('data.sources.0.product_price', null)
            ->assertJsonPath('data.sources.0.product_thumbnail', null);
    }

    public function test_chat_passes_recent_history_to_completion_and_uses_it_for_retrieval(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create(['name' => 'Sofa Vòm Mây']);

        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, 8, 0.01)]]]], 200),
            '*generateContent*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Kích thước là 210 × 90 × 80 cm.']]]]],
            ], 200),
        ]);
        $this->mock(RetrieveContext::class, function ($mock) use ($product) {
            $mock->shouldReceive('execute')->andReturn(collect([
                (object) ['entity_type' => 'product', 'entity_id' => $product->id, 'content' => 'Kích thước 210 × 90 × 80 cm', 'similarity' => 0.9],
            ]));
        });

        $this->actingAs($user)->postJson('/api/ai/chat', [
            'message' => 'Kích thước của nó là bao nhiêu?',
            'history' => [
                ['role' => 'user', 'text' => 'Sofa Vòm Mây hợp phòng 4 × 4 m không?'],
                ['role' => 'assistant', 'text' => 'Có thể phù hợp nếu còn đủ lối đi.'],
            ],
        ])->assertOk();

        Http::assertSent(function ($request) {
            $data = $request->data();
            if (str_contains($request->url(), ':predict')) {
                return str_contains((string) data_get($data, 'instances.0.content'), 'Sofa Vòm Mây');
            }
            if (str_contains($request->url(), 'generateContent')) {
                return data_get($data, 'contents.0.role') === 'user'
                    && data_get($data, 'contents.1.role') === 'model'
                    && data_get($data, 'contents.2.parts.0.text') === 'Kích thước của nó là bao nhiêu?';
            }

            return true;
        });
    }

    /**
     * gemini-2.5-flash bills "thinking" tokens against maxOutputTokens; left on, they
     * starve the reply (empty text → fallback). The completion request must disable
     * thinking and leave room for the answer. Same root cause as the SEO draft bug.
     */
    public function test_chat_disables_thinking_and_requests_ample_output(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create(['name' => 'IKEA Kallax']);

        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, 8, 0.01)]]]], 200),
            '*generateContent*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'IKEA Kallax có giá 2.500.000đ.']]]]],
            ], 200),
        ]);
        $this->mock(RetrieveContext::class, function ($mock) use ($product) {
            $mock->shouldReceive('execute')->andReturn(collect([
                (object) ['entity_type' => 'product', 'entity_id' => $product->id, 'content' => 'IKEA Kallax là sản phẩm nội thất.', 'similarity' => 0.9],
            ]));
        });

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'IKEA Kallax giá bao nhiêu?'])
            ->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'generateContent')) {
                return false; // ignore the embedding :predict call
            }
            $config = $request->data()['generationConfig'] ?? [];

            return ($config['thinkingConfig']['thinkingBudget'] ?? null) === 0
                && ($config['maxOutputTokens'] ?? 0) >= 1024;
        });
    }

    // ─── Failure cases ───────────────────────────────────────────────────────

    public function test_chat_fails_when_gemini_embedding_service_unavailable(): void
    {
        $user = User::factory()->verified()->create();

        Http::fake([
            '*:predict' => Http::response(['error' => ['message' => 'invalid api key']], 500),
        ]);

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'Sản phẩm nào bán chạy nhất?'])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'AI_SERVICE_UNAVAILABLE');
    }

    public function test_chat_fails_when_per_minute_budget_exceeded(): void
    {
        $user = User::factory()->verified()->create();
        $this->fakeEmbedding();

        $minuteKey = "ai_chat:user:{$user->id}:m:".now()->format('YmdHi');
        Cache::put($minuteKey, 10, now()->addMinute());

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'Sản phẩm nào bán chạy nhất?'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'AI_TOKEN_BUDGET_EXCEEDED');
    }

    public function test_chat_fails_when_daily_budget_exceeded(): void
    {
        $user = User::factory()->verified()->create();
        $this->fakeEmbedding();

        $dailyKey = "ai_chat:user:{$user->id}:d:".now()->format('Ymd');
        Cache::put($dailyKey, 50, now()->endOfDay());

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'Sản phẩm nào bán chạy nhất?'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'AI_TOKEN_BUDGET_EXCEEDED');
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_chat_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $this->fakeEmbedding();

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'Sản phẩm nào bán chạy nhất?'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['reply', 'sources']]);
    }

    // ─── Budget ──────────────────────────────────────────────────────────────

    public function test_a_failed_completion_does_not_consume_the_budget(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create(['name' => 'IKEA Kallax']);

        Http::fake([
            '*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, 8, 0.01)]]]], 200),
            '*generateContent*' => Http::response(['error' => ['message' => 'overloaded']], 500),
        ]);
        $this->mock(RetrieveContext::class, function ($mock) use ($product) {
            $mock->shouldReceive('execute')->andReturn(collect([
                (object) ['entity_type' => 'product', 'entity_id' => $product->id, 'content' => 'x', 'similarity' => 0.9],
            ]));
        });

        $this->actingAs($user)
            ->postJson('/api/ai/chat', ['message' => 'giá bao nhiêu?'])
            ->assertStatus(503);

        // The failed completion must be refunded — the per-minute counter is back to 0.
        $key = "ai_chat:user:{$user->id}:m:".now()->format('YmdHi');
        $this->assertSame(0, (int) Cache::get($key));
    }
}
