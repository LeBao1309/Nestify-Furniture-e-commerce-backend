# 10 — AI / RAG: Chatbot + Embeddings

> **Phụ thuộc:** `01-foundation`, `03-catalog`
> **Complexity:** L — async pipeline, vector search, LLM integration
> **Reference:** `docs/11-ai-rag.md` cho full pipeline diagram

---

## Artisan setup commands

```bash
php artisan make:request Ai/ChatRequest
php artisan make:job ProcessOutboxEvents
touch app/Services/AiChatService.php
touch app/Actions/GenerateEmbedding.php
touch app/Actions/RetrieveContext.php
touch app/Http/Controllers/AiChatController.php
```

---

## Response contract

```json
// POST /api/ai/chat → 200
{
  "data": {
    "reply": "Dạ, IKEA Kallax có giá 2.500.000đ với kích thước 77x77cm...",
    "sources": [
      { "entity_type": "product", "entity_id": 5, "product_name": "IKEA Kallax" }
    ]
  }
}

// Rate limit exceeded → 429
{ "error": { "code": "AI_TOKEN_BUDGET_EXCEEDED", "message": "Bạn đã dùng hết lượt chat hôm nay." } }
```

---

## Layer checklist

### Action: GenerateEmbedding

**Artisan:** `touch app/Actions/GenerateEmbedding.php`

**Tại sao:** Embedding generation dùng ở 2 nơi: `ProcessOutboxEvents` (index) và `AiChatService` (query). Tách Action để reuse và mock trong tests.

**Cách làm:**
```php
class GenerateEmbedding
{
    public function execute(string $text): array  // returns float[]
    {
        $response = Http::withToken(config('services.openai.key'))
            ->post('https://api.openai.com/v1/embeddings', [
                'model' => 'text-embedding-3-small',  // 1536 dims
                'input' => $text,
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException('OpenAI embedding request failed: ' . $response->body());
        }

        return $response->json('data.0.embedding');
    }
}
```

**Kết quả hoàn thành:**
- [ ] Model `text-embedding-3-small` — không dùng `ada-002`
- [ ] Throw exception nếu OpenAI request fail — Job sẽ retry

**Optimize:** Batch embedding nếu cần embed nhiều chunks — 1 API call với array input thay vì nhiều calls.

---

### Action: RetrieveContext

**Artisan:** `touch app/Actions/RetrieveContext.php`

**Tại sao:** Vector similarity search với HNSW index — query nhanh O(log n). Distance threshold loại bỏ context không liên quan.

**Cách làm:**
```php
class RetrieveContext
{
    public function execute(array $queryEmbedding, int $limit = 5): Collection
    {
        $vector = '[' . implode(',', $queryEmbedding) . ']';

        return DB::select("
            SELECT e.entity_type, e.entity_id, e.chunk_text,
                   1 - (e.embedding <=> ?::vector) AS similarity
            FROM embeddings e
            WHERE e.embedding <=> ?::vector < 0.4   -- cosine distance threshold
            ORDER BY e.embedding <=> ?::vector
            LIMIT ?
        ", [$vector, $vector, $vector, $limit]);
    }
}
```

**Kết quả hoàn thành:**
- [ ] Distance threshold `< 0.4` — loại context không liên quan
- [ ] Trả raw DB rows để AiChatService format

**Optimize:** Distance threshold `< 0.4` loại context không liên quan — tránh hallucination từ noise.

---

### Job: ProcessOutboxEvents

**Artisan:** `php artisan make:job ProcessOutboxEvents`

**Tại sao:** Outbox pattern — process embeddings async, không block product create/update. `FOR UPDATE SKIP LOCKED` cho phép nhiều worker song song.

**Cách làm:**
```php
class ProcessOutboxEvents implements ShouldQueue
{
    public function handle(GenerateEmbedding $generateEmbedding): void
    {
        // FOR UPDATE SKIP LOCKED — nhiều worker không conflict
        $events = DB::select("
            SELECT * FROM outbox_events
            WHERE status IN ('pending', 'failed') AND attempts < 3
            ORDER BY created_at
            LIMIT 50
            FOR UPDATE SKIP LOCKED
        ");

        foreach ($events as $event) {
            DB::update("UPDATE outbox_events SET status='processing', attempts=attempts+1 WHERE id=?", [$event->id]);

            try {
                $entity = match($event->entity_type) {
                    'product' => Product::findOrFail($event->entity_id),
                    'review'  => Review::findOrFail($event->entity_id),
                };

                $text = match($event->entity_type) {
                    'product' => "{$entity->name}. {$entity->description}. " . json_encode($entity->attributes),
                    'review'  => "{$entity->title}. {$entity->body}",
                };

                // Chunk nếu text dài (> 800 tokens ≈ 3200 chars)
                $chunks = str_split($text, 3200);
                foreach ($chunks as $index => $chunk) {
                    $embedding = $generateEmbedding->execute($chunk);
                    DB::statement("
                        INSERT INTO embeddings (entity_type, entity_id, chunk_index, chunk_text, embedding)
                        VALUES (?, ?, ?, ?, ?::vector)
                        ON CONFLICT (entity_type, entity_id, chunk_index)
                        DO UPDATE SET chunk_text=EXCLUDED.chunk_text, embedding=EXCLUDED.embedding
                    ", [$event->entity_type, $event->entity_id, $index, $chunk,
                        '[' . implode(',', $embedding) . ']']);
                }

                DB::update("UPDATE outbox_events SET status='processed', processed_at=NOW() WHERE id=?", [$event->id]);
            } catch (\Throwable $e) {
                DB::update("UPDATE outbox_events SET status='failed' WHERE id=?", [$event->id]);
                Log::error('outbox.process.failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
```
Schedule:
```php
Schedule::job(new ProcessOutboxEvents)->everyMinute();
```

**Kết quả hoàn thành:**
- [ ] `FOR UPDATE SKIP LOCKED` — nhiều worker không xử lý cùng 1 event
- [ ] Upsert embedding — re-index product không tạo duplicate
- [ ] Retry tối đa 3 lần (`attempts < 3`)

**Optimize:** `LIMIT 50 FOR UPDATE SKIP LOCKED` — không lock toàn bảng, worker song song không conflict. Adjust limit theo throughput cần thiết.

---

### Service: AiChatService

**Artisan:** Tạo thủ công: `touch app/Services/AiChatService.php`

**Tại sao:** Orchestrate embedding query + context retrieval + LLM call + rate limit check.

**Cách làm:**
```php
class AiChatService
{
    public function __construct(
        private GenerateEmbedding $generateEmbedding,
        private RetrieveContext $retrieveContext,
    ) {}

    public function chat(string $message, User $user): array
    {
        $this->checkBudget($user);

        $embedding = $this->generateEmbedding->execute($message);
        $contexts  = $this->retrieveContext->execute($embedding);

        $contextText = collect($contexts)
            ->map(fn($c) => $c->chunk_text)
            ->implode("\n---\n");

        $response = Http::withToken(config('services.openai.key'))
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => "Bạn là trợ lý tư vấn nội thất. Chỉ trả lời dựa trên thông tin sản phẩm được cung cấp. Nếu không có thông tin, trả lời: 'Tôi không có thông tin này.'\n\nSản phẩm:\n{$contextText}"],
                    ['role' => 'user', 'content' => $message],
                ],
                'max_tokens' => 500,
            ]);

        return [
            'reply'   => $response->json('choices.0.message.content'),
            'sources' => collect($contexts)->map(fn($c) => [
                'entity_type' => $c->entity_type,
                'entity_id'   => $c->entity_id,
            ])->unique()->values()->toArray(),
        ];
    }

    private function checkBudget(User $user): void
    {
        // 10/min + 50/day per user (xem docs/06-api.md)
        // Implement bằng Laravel RateLimiter hoặc Redis counter
        $dailyKey = "ai_chat_daily:{$user->id}:" . now()->format('Y-m-d');
        if (Cache::increment($dailyKey) > 50) {
            Cache::decrement($dailyKey);
            throw new AiTokenBudgetExceededException();
        }
        Cache::expire($dailyKey, 86400);
    }
}
```

**Kết quả hoàn thành:**
- [ ] Fallback phrase khi context rỗng: "Tôi không có thông tin này."
- [ ] Daily limit 50 requests/user
- [ ] Sources trả về để FE link đến product

**Optimize:** Daily budget check bằng Redis atomic increment — không cần DB query cho rate limit.

---

## Acceptance criteria

- [ ] Outbox event được process → embedding upserted
- [ ] `POST /api/ai/chat` với question về product → reply có liên quan
- [ ] Rate limit > 50/day → 429 `AI_TOKEN_BUDGET_EXCEEDED`
- [ ] `FOR UPDATE SKIP LOCKED` test: 2 workers không process cùng event
