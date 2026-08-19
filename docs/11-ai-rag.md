# 11 — AI / RAG Pipeline

> **Status:** Reference — synced với code thực tế (Vertex AI, gọi trực tiếp qua Laravel `Http`).
> **Last updated:** 2026-06-28
> **See also:** [`04-database.md`](04-database.md) (`outbox_events`, `embeddings`), [`08-security.md`](08-security.md) (rate limits), [`09-observability.md`](09-observability.md).
>
> **Provider:** Google Vertex AI (`{location}-aiplatform.googleapis.com`), auth bằng **OAuth2 qua Application Default Credentials** (`google/auth`). **Không dùng SDK** — gọi qua `Illuminate\Support\Facades\Http`, token lấy qua `App\Services\Ai\VertexTokenProvider` (prod: `AdcVertexTokenProvider`). Config ở `config/services.php` (`services.vertex.*`).

---

## Pipeline overview

```mermaid
sequenceDiagram
    actor Admin
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Sched as Scheduler (every 1 min)
    participant Worker as ProcessOutboxEvents
    participant Vertex as Vertex AI

    Admin->>App: PATCH /admin/products/{id}
    App->>DB: BEGIN TX
    App->>DB: UPDATE products
    App->>DB: INSERT outbox_events (pending)
    App->>DB: COMMIT TX

    loop every 1 minute
        Sched->>Worker: dispatch
        Worker->>DB: SELECT FOR UPDATE SKIP LOCKED (LIMIT 50)
        loop mỗi chunk của mỗi event
            Worker->>Vertex: :predict (gemini-embedding-001, RETRIEVAL_DOCUMENT, dim=1536)
            Vertex-->>Worker: predictions.0.embeddings.values
            Worker->>DB: UPSERT embeddings + UPDATE embedding::vector
        end
        Worker->>DB: UPDATE outbox_events SET status='processed'
    end
```

Trigger entities: `products` (on name/description/attributes change), `reviews` (on status → `approved`). Observer ghi `outbox_events (pending)`; `ProcessOutboxEvents` (Action, chạy qua `ProcessOutboxCommand` trong scheduler) xử lý.

### Claim, retry và crash semantics

Mỗi phút scheduler gọi `process:outbox`. `ProcessOutboxEvents` mở transaction, chọn tối đa 50 row `pending|failed`, `attempts < 3`, theo FIFO; PostgreSQL dùng `FOR UPDATE SKIP LOCKED` để nhiều worker không claim cùng row. Trong cùng transaction nó chuyển row sang `processing` và tăng attempt, sau đó xử lý từng event độc lập. Thành công ghi `processed/processed_at`; exception ghi `failed/error_message`, nên lần scheduler sau có thể thử lại tới attempt thứ ba mà không chặn event khác.

Embedding upsert theo `(entity_type, entity_id, chunk_index)` nên retry không tạo duplicate. Tuy nhiên khi nội dung mới có **ít chunk hơn** nội dung cũ, processor hiện không xoá các chunk index dư; retrieval có thể còn thấy tail cũ. Quan trọng hơn, process chết sau commit claim nhưng trước khi đổi `processing` thành processed/failed sẽ để row mắc ở `processing` vĩnh viễn vì claim query không reclaim trạng thái này. Đây là khoảng hở durability hiện hữu, không phải queue retry bảo đảm.

**Needs human confirmation:** production có thực sự chạy scheduler/worker đúng topology và có monitor row `processing` treo hay không không thể xác nhận từ code.

---

## Chunking

Code hiện tại (`ProcessOutboxEvents`):

### Product

- Input: `"{name}. {description}. " . json_encode($attributes)`.
- Split cố định **3200 ký tự/chunk** (`str_split`, `CHUNK_SIZE=3200` ≈ 800 token). `chunk_index` bắt đầu từ 0.

### Review

- Input: `"{title}. {body}"`.
- Cùng quy tắc split 3200 ký tự; review thường chỉ ra 1 chunk.

> **Lưu ý:** split theo ký tự đơn giản (không token-aware, không overlap). Nếu sau này cần chunk theo paragraph/overlap để cải thiện recall thì đó là nâng cấp riêng — xem [`decisions-pending.md`](decisions-pending.md).

### UNIQUE constraint

`embeddings(entity_type, entity_id, chunk_index)` — `updateOrCreate` trên mỗi lần re-generate, không bao giờ insert trùng.

---

## Embedding

- **Model:** `gemini-embedding-001` (`GenerateEmbedding::MODEL`), endpoint **`:predict`**.
- **Dimensions:** 1536 (`outputDimensionality=1536`, khớp cột `vector(1536)` sẵn có → không đổi schema).
- **task_type:** `RETRIEVAL_DOCUMENT` (indexing outbox events) / `RETRIEVAL_QUERY` (embed câu hỏi chat).
- **Batching:** **không batch** — mỗi chunk là một request `:predict` riêng (timeout 15s). Đủ cho volume hiện tại; batch nhiều text/request là tối ưu tương lai nếu quota/throughput cần.
- **Request** (qua `App\Services\Ai\VertexClient::embed`, gọi từ `App\Actions\GenerateEmbedding`):

```php
// VertexClient::embed() — token được inject tự động từ VertexTokenProvider
Http::withToken($token)
    ->timeout(15)
    ->post($baseUrl.'/models/gemini-embedding-001:predict', [
        'instances'  => [['content' => $text, 'task_type' => 'RETRIEVAL_DOCUMENT']],
        'parameters' => ['outputDimensionality' => 1536],
    ]);

// $response->failed() → throw AiServiceUnavailableException()
$vector = $response->json('predictions.0.embeddings.values'); // float[1536]
```

- **Store:** bảng `embeddings`:
  - `entity_type` — `product` | `review`.
  - `entity_id` — FK tới bảng tương ứng.
  - `chunk_index` — 0-based.
  - `content` — đúng nội dung chunk (để debug + re-rank).
  - `embedding` — `vector(1536)` (ghi bằng `UPDATE ... ?::vector` vì Eloquent không cast vector trực tiếp).
  - `model_version` — `gemini-embedding-001` (cho migration tương lai).
  - `created_at`, `updated_at`.

---

## Retrieval

Triggered từ `POST /api/ai/chat` (`ChatbotService` → `RetrieveContext`).

### Step 0: Scope guard

Backend chuẩn hóa và kiểm tra phạm vi trên câu hỏi hiện tại trước. Chỉ khi message có đại từ/cụm tham chiếu rõ
như “cái đó”, “nó”, “loại này” hoặc “vừa gợi ý” mới dùng hai câu user gần nhất để xác nhận phạm vi. Nhờ vậy,
từ khóa “Nestify” ở lượt trước không làm một câu độc lập như `1+1=?` lọt qua guard. Câu ngoài phạm vi trả câu
chuyển hướng cố định với `sources: []`; bước này chạy trước budget, embedding và completion nên không gọi Vertex
và không tiêu hao hạn mức.

### Step 1: Embed query

Cùng model với stored embeddings (`gemini-embedding-001`), `task_type = RETRIEVAL_QUERY`.

### Step 2: Similarity search (`App\Actions\RetrieveContext`)

```sql
SELECT entity_type, entity_id, content,
       1 - (embedding <=> ?::vector) AS similarity
FROM embeddings
WHERE embedding IS NOT NULL
  AND embedding <=> ?::vector < ?      -- DISTANCE_THRESHOLD = 0.4 (similarity > 0.6)
ORDER BY embedding <=> ?::vector
LIMIT ?;                               -- mặc định 5
```

- HNSW index → sub-ms cho <1M rows.
- **Threshold:** cosine distance `< 0.4` (tương đương similarity `> 0.6`). Chunk dưới ngưỡng bị loại ngay trong query.
- **Chỉ chạy trên pgsql.** Nếu driver != pgsql hoặc query embedding rỗng → trả về collection rỗng (test trên sqlite skip phần này).

### Step 3: Assemble context

`ChatbotService` chuẩn hóa câu hỏi và từng chunk, bỏ stop-word rồi loại các chunk không chia sẻ từ khóa đối tượng có nghĩa. Lớp precision này xử lý trường hợp vector gần về chủ đề mua sắm nhưng sai đối tượng, ví dụ “đàn piano” kéo nhầm bàn/giường. Sau đó service nối các chunk còn lại bằng separator `\n---\n` và đưa vào `systemInstruction`. Sources chỉ được dựng từ context đã qua lọc.

> Re-rank theo recency và lọc active/approved ở tầng query **chưa implement** — hiện dựa vào threshold + việc embedding chỉ được tạo cho product active / review approved (Observer trigger). Recency-decay rerank là nâng cấp tương lai.

---

## Prompt + LLM call

`ChatbotService::generateReply` dùng `gemini-2.0-flash` qua `VertexClient::generateContent` (endpoint `:generateContent`):

```php
$systemInstruction =
    "Bạn là trợ lý tư vấn nội thất. Chỉ trả lời dựa trên thông tin sản phẩm được cung cấp. "
  . "Nếu không có thông tin, trả lời: 'Tôi không có thông tin này.'\n\nSản phẩm:\n{$contextText}";

// $this->vertex = VertexClient; token tự động từ VertexTokenProvider
$response = $this->vertex->generateContent(config('services.vertex.chat_model'), [
    'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
    'contents'          => [['role' => 'user', 'parts' => [['text' => $message]]]],
    'generationConfig'  => ['maxOutputTokens' => 500],
]);

// $response->failed() → throw AiServiceUnavailableException() (sẽ refund budget)
$reply = $response->json('candidates.0.content.parts.0.text') ?? 'Tôi không có thông tin này.';
```

---

## Fallback

**NEVER gọi LLM khi câu hỏi ngoài phạm vi hoặc không có context.** Nếu `RetrieveContext` trả về collection rỗng (không chunk nào dưới threshold 0.4) → trả thẳng:

```
Mình chưa tìm thấy dữ liệu sản phẩm phù hợp để xác nhận chi tiết này.
```

(`ChatbotService::NO_CONTEXT_REPLY`, `sources: []`). Việc này chặn LLM bịa khi catalog không có thông tin liên quan.

---

## Rate limit + budget

**Budget thực tế là giới hạn SỐ REQUEST, không phải token budget.**

### Per-user (`ChatbotService::checkBudget`)

- `MINUTE_LIMIT = 10` request/phút, key Cache `ai_chat:{user_id}:m:{YmdHi}`.
- `DAILY_LIMIT = 50` request/ngày, key Cache `ai_chat:{user_id}:d:{Ymd}`.
- Increment up-front (gate concurrent atomically). Vượt → `429 AI_TOKEN_BUDGET_EXCEEDED` (`AiTokenBudgetExceededException`).
- **Refund:** nếu Vertex AI lỗi (`AiServiceUnavailableException`) → `Cache::decrement` cả 2 counter để không phạt oan user.

> Không có global token counter. Nếu cần kiểm soát chi phí theo token (Vertex AI billing), đó là tính năng mới — track ở [`decisions-pending.md`](decisions-pending.md).

### Logging

`ChatbotService` log `[AI] chat` (user_id) + log error khi request fail (status + message, không log PII). Không log token usage (Vertex AI response không được parse usage hiện tại).

---

## Model version migration

Khi đổi embedding model (vd. `gemini-embedding-001` → model mới khác dimension):

1. **Expand:** thêm cột `embedding_v2 vector(N)` + `model_version_v2`. Dual-write trên event mới.
2. **Backfill:** batch job re-embed các row hiện có vào `embedding_v2`. Rate-limit để giữ trong quota Vertex AI.
3. **Verify:** sample 100 query so song song (v1 vs v2, đo overlap top-K).
4. **Cutover:** chuyển reader sang `embedding_v2`.
5. **Contract:** drop cột `embedding` cũ + field backfill sau 1 release cycle.

Nếu model mới vẫn 1536-dim (như `gemini-embedding-001` với `outputDimensionality=1536`) thì chỉ cần re-embed vào cột cũ + cập nhật `model_version`, không cần expand-contract.

**Playbook chi tiết deferred** → `decisions-pending.md`.

---

## Observability

- Log mỗi outbox event fail (`[AI] outbox event processing failed`: event_id, entity_type, entity_id, exception, error).
- Log chat request + lỗi provider.
- Admin review endpoint cho AI sessions: chưa có (thêm khi cần, theo `06-api.md`).
- Laravel report/log lỗi (API timeout, rate limit, ADC/quota); Sentry chưa được cài.

---

## Safety

- **Input length:** max 500 ký tự (FormRequest). Quá dài → `422 VALIDATION_FAILED`.
- **Strip HTML** với free-text trước khi gửi Vertex AI (chuẩn input-validation trong [`08-security.md`](08-security.md)).
- **Prompt injection defense** — `systemInstruction` ràng buộc chỉ trả lời theo context + câu fallback cố định. Guard regex (block `ignore previous instructions`, literal `System:`) là hardening bổ sung nếu cần.
- **Output:** chỉ lấy `candidates.0.content.parts.0.text`; fallback về `NO_CONTEXT_REPLY` nếu thiếu.

---

## Testing

- `Tests\TestCase::setUp()` inject một anonymous class implement `VertexTokenProvider` trả về `'test-token'` — mọi test đều không cần GCP credential thật.
- Feature: `POST /api/ai/chat` happy path với `Http::fake(['*:predict' => ..., '*generateContent*' => ...])` — xem `tests/Feature/Ai/ChatTest.php` (helper `fakeEmbedding()`).
- Feature: fallback path (không có context → `NO_CONTEXT_REPLY`).
- Feature: rate limit (request thứ 11 trong 1 phút → 429); refund budget khi provider lỗi.
- Outbox: `tests/Feature/Ai/ProcessOutboxEventsTest.php` (`Http::fake` với `'*:predict'`, assert upsert + status).
- Retrieval (pgsql-gated): `tests/Feature/Ai/RetrieveContextTest.php` — `markTestSkipped` nếu driver != pgsql; insert vector raw rồi assert cosine ordering + threshold 0.4.

Fake bằng `Http::fake()` khớp URL endpoint — **không có SDK fake**, không có fixture folder. Xem [`07-testing.md`](07-testing.md).

---

## Backfill

Để re-embed toàn bộ dữ liệu hiện có (vd. sau khi migrate sang Vertex AI):

```bash
php artisan ai:backfill-embeddings
```

Lệnh này duyệt toàn bộ `products` (active) và `reviews` (approved), gọi `:predict` cho mỗi chunk và upsert vào bảng `embeddings`. Chạy 1 lần sau prod cutover hoặc khi đổi embedding model.

---

## Open questions

Đã close: provider = Vertex AI (`gemini-2.0-flash` + `gemini-embedding-001`), fallback rule, rate limit (request-count), prompt template. Còn open: Vietnamese FTS integration, token-aware chunking + overlap, recency re-rank, global token-cost budget — xem [`decisions-pending.md`](decisions-pending.md).
