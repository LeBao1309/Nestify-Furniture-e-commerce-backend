# 11 — AI / RAG Pipeline

> **Status:** Reference.
> **Last updated:** 2026-04-16
> **See also:** [`04-database.md`](04-database.md) (`outbox_events`, `embeddings`), [`08-security.md`](08-security.md) (rate limits), [`09-observability.md`](09-observability.md).

---

## Pipeline overview

```mermaid
sequenceDiagram
    actor Admin
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Sched as Scheduler (every 1 min)
    participant Worker as ProcessOutboxEvents
    participant OAI as OpenAI API

    Admin->>App: PATCH /admin/products/{id}
    App->>DB: BEGIN TX
    App->>DB: UPDATE products
    App->>DB: INSERT outbox_events (pending)
    App->>DB: COMMIT TX

    loop every 1 minute
        Sched->>Worker: dispatch
        Worker->>DB: SELECT FOR UPDATE SKIP LOCKED (LIMIT 100)
        Worker->>OAI: batch embeddings (text-embedding-3-small)
        OAI-->>Worker: vectors
        Worker->>DB: UPSERT embeddings
        Worker->>DB: UPDATE outbox_events SET status='processed'
    end
```

Trigger entities: `products` (on name/description/attributes change), `reviews` (on status → `approved`).

---

## Chunking

### Product

- Input: `{name}\n\n{description}\n\nAttributes: {formatted_kv}`.
- Token count (using `tiktoken` or rough 1 token ≈ 4 chars):
  - ≤ 500 tokens → **1 chunk**.
  - > 500 tokens → split by paragraph, **overlap 50 tokens** between adjacent chunks.
- `chunk_index` starts at 0.

### Review

- Input: review body only (product info already embedded separately).
- Always **1 chunk**. Reviews rarely exceed 500 tokens.
- If a review is truncated at submit to ≤ 1000 chars, no chunking needed.

### Target

- **300–500 tokens per chunk**, max 1000.

### UNIQUE constraint

`embeddings(entity_type, entity_id, chunk_index)` — upsert on each re-generation, never insert duplicate.

---

## Embedding

- **Model:** `text-embedding-3-small`.
- **Dimensions:** 1536 (same as legacy `ada-002` → no schema change on model swap).
- **Batching:** OpenAI embedding API accepts arrays up to 100 texts. Worker batches events until 100 texts or 5s timeout.
- **Request:**

```php
$response = OpenAI::embeddings()->create([
    'model' => 'text-embedding-3-small',
    'input' => $texts, // array of strings, up to 100
]);
```

- **Store:** `embeddings` table:
  - `entity_type` — `product` | `review`.
  - `entity_id` — FK to that table.
  - `chunk_index` — 0-based.
  - `content` — the exact chunk text (for debugging + re-ranking).
  - `embedding` — `vector(1536)`.
  - `model_version` — `text-embedding-3-small` (for future migration).
  - `created_at`, `updated_at`.

---

## Retrieval

Triggered from `POST /api/ai/chat`.

### Step 1: Embed query

Same model as stored embeddings.

### Step 2: Similarity search

```sql
SELECT e.*, (e.embedding <=> $1::vector) AS distance
FROM embeddings e
WHERE e.entity_type IN ('product', 'review')
ORDER BY e.embedding <=> $1::vector
LIMIT 20;
```

HNSW index → sub-ms for <1M rows.

### Step 3: Filter + re-rank

- Drop embeddings whose parent is inactive/rejected:
  - Join to `products` where `status = 'active'`.
  - Join to `reviews` where `status = 'approved'`.
- Re-rank top 20 → top 10 by `similarity × recency_decay`:
  - `recency_decay = exp(-age_days / 90)` — 3-month half-life.

### Step 4: Assemble context

Concatenate top 10 chunks with metadata markers:

```
[product:123] Ghế sofa da cao cấp... Chất liệu: da bò thật, ...
[review:456] Mình dùng ghế này 6 tháng thấy vẫn bền, ...
```

Cap total context at **3000 tokens** (≈ 12000 chars). Trim oldest chunks if exceeded.

---

## Prompt template

```
System: Bạn là trợ lý tư vấn nội thất. Chỉ trả lời dựa trên context được cung cấp.
Nếu không có trong context, nói thật "Tôi không có thông tin này" — không bịa.
Trả lời ngắn gọn, tiếng Việt, có cite [product_id] hoặc [review_id].

Context:
{top_k_chunks_with_metadata}

User: {query}
```

### LLM call

```php
$response = OpenAI::chat()->create([
    'model' => 'gpt-4o-mini',
    'temperature' => 0.3,
    'max_tokens' => 500,
    'messages' => [
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'user', 'content' => $userQuery],
    ],
]);
```

---

## Fallback

**NEVER call LLM without context.** If:

- Fewer than 3 chunks with `distance < 0.25` (similarity > 0.75), OR
- Context token count < 100 tokens

→ respond with canned message:

```
Tôi không tìm thấy sản phẩm phù hợp với câu hỏi này. Bạn có thể thử:
- Tìm kiếm sản phẩm theo danh mục
- Liên hệ hỗ trợ: support@nestify.vn
```

This prevents the LLM from hallucinating when the catalog is silent on a topic.

---

## Rate limit + cost budget

### Per-user

From `08-security.md`:
- 10 calls/min per user.
- 50 calls/day per user.

### Global daily token budget

- Env: `OPENAI_DAILY_TOKEN_BUDGET=200000`.
- Redis counter: `ai:tokens:2026-04-16` — INCR by `(prompt_tokens + completion_tokens)` after each call.
- Check before call: if budget exhausted → `429 AI_TOKEN_BUDGET_EXCEEDED`.
- Key TTL: 48h (buffer past midnight).

### Logging

```php
Log::info('ai.chat.completion', [
    'user_id' => auth()->id(),
    'session_id' => $sessionId,
    'prompt_tokens' => $response->usage->promptTokens,
    'completion_tokens' => $response->usage->completionTokens,
    'retrieved_entity_ids' => $contextIds,
    'fallback' => $fallbackUsed,
]);
```

---

## Model version migration

When swapping embedding model (e.g. `text-embedding-3-small` → `text-embedding-3-large`):

1. **Expand:** add `embedding_v2 vector(3072)` column, `model_version_v2` column. Dual-write on new events.
2. **Backfill:** batch job re-embeds existing rows into `embedding_v2` with new model. Rate-limited to stay within OpenAI quota.
3. **Verify:** sample 100 queries side-by-side (v1 vs v2 top-10 overlap metric).
4. **Cutover:** swap reader to use `embedding_v2`.
5. **Contract:** drop old `embedding` column + backfill fields after 1 release cycle.

**Detailed playbook deferred** → `decisions-pending.md` item 12.

---

## Observability

- Log every chatbot session: query, retrieved chunk IDs, response, token usage, fallback flag.
- Admin review endpoint: `GET /api/admin/ai/sessions` (per `06-api.md`, add as admin-scope feature when needed).
- Sentry captures errors (API timeout, rate limit, invalid key).

---

## Safety

- **Input length:** max 500 chars. Reject longer with `400 VALIDATION_FAILED`.
- **Strip HTML** before sending to OpenAI (`strip_tags`).
- **Prompt injection defense** (basic regex guard):
  - Block queries matching `/\b(ignore|bỏ qua)\s+(previous|instructions|trên)\b/i`.
  - Block queries containing literal `System:` or `role:\s*system`.
- **Output defense:** trust but log; if output contains suspicious patterns (markdown image URL, HTML tags), strip before returning to client.

---

## Testing

- Unit: prompt template rendering, chunking logic, re-rank scoring.
- Feature: `POST /api/ai/chat` happy path with mocked OpenAI (`OpenAI::fake`).
- Feature: fallback path (low similarity).
- Feature: rate limit (11th request in a minute returns 429).
- Integration (manual, `PAYMENT_TEST_INTEGRATION=0` equivalent `OPENAI_LIVE_TEST=1`): single live call sanity-check before release.

Fixtures in `tests/Fixtures/openai/`:
- `chat.happy.json`
- `chat.fallback.json`
- `embedding.batch10.json`

---

## Open questions

Đã close: chunk sizes, fallback rule, rate limits, prompt template. Còn open: Vietnamese FTS integration, embedding model migration playbook — xem [`decisions-pending.md`](decisions-pending.md).
