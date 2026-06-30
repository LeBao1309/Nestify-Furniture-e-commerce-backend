# Vertex AI Migration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move all AI calls (embeddings, chatbot, product-description SEO) from the Google AI Studio API (API key) to Vertex AI (OAuth via ADC), fixing the prod `401 ACCESS_TOKEN_TYPE_UNSUPPORTED` failure.

**Architecture:** A single `VertexClient` performs all Vertex HTTP calls; a `VertexTokenProvider` (ADC + token cache) supplies the OAuth bearer token and is fakeable in tests. The three existing call sites become thin consumers. Models, dimensions, and request bodies stay as-is except embeddings move from `:embedContent` to `:predict`.

**Tech Stack:** Laravel 13 / PHP 8.4, `Illuminate\Support\Facades\Http`, `google/auth` Composer package, pgvector, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-06-28-vertex-ai-migration-design.md`

## Global Constraints

- **All paths are inside `Nestify-Furniture-e-commerce-backend/src/`** unless noted. The repo root for git is `Nestify-Furniture-e-commerce-backend/`.
- **STAGE ONLY — never `git commit`.** Each task ends with `git add` of its files. (User rule: no commits until explicitly asked.)
- **Provider:** Vertex AI, host `https://{location}-aiplatform.googleapis.com`, **location `asia-southeast1`**.
- **Models (verbatim, unchanged):** chat `gemini-2.0-flash`, embedding `gemini-embedding-001`.
- **Embedding dimensions: `1536`** — `embeddings.embedding` stays `vector(1536)`. **No DB schema change.**
- **Auth:** OAuth2 bearer via ADC, scope `https://www.googleapis.com/auth/cloud-platform`. No API key, no key file on prod.
- **Embedding endpoint is `:predict`** with body `{instances:[{content,task_type}], parameters:{outputDimensionality:1536}}`; response vector at `predictions.0.embeddings.values`.
- **task_type:** `RETRIEVAL_DOCUMENT` when indexing, `RETRIEVAL_QUERY` for the chat query.
- **Tests never hit GCP:** `VertexTokenProvider` is bound to a fake in `Tests\TestCase`; HTTP is faked via `Http::fake`.
- **Error contract unchanged:** any provider failure → `AiServiceUnavailableException` → `503 AI_SERVICE_UNAVAILABLE`; chat refunds budget on failure. All UI copy Vietnamese.
- **Run a single test class:** `php artisan test --filter=ClassName` (from `src/`). If PHP isn't available locally, run inside the app Docker image (sqlite `:memory:`, `--entrypoint sh`, run `php artisan config:clear` first) per `be-tests-sqlite-docker` convention.

---

### Task 1: Add `google/auth` dependency + Vertex config (additive, non-breaking)

**Files:**
- Modify: `composer.json` (add `google/auth`)
- Modify: `config/services.php` (add `vertex` block — keep `gemini` for now)
- Modify: `.env.example` (add Vertex vars — keep Gemini for now)
- Test: `tests/Unit/VertexConfigTest.php`

**Interfaces:**
- Produces: config keys `services.vertex.{project_id,location,chat_model,embed_model,embed_dimensions}`.

- [ ] **Step 1: Install the auth library**

Run (from `src/`): `composer require google/auth`
Expected: `composer.json` + `composer.lock` updated; `vendor/google/auth` present.

- [ ] **Step 2: Write the failing test**

`tests/Unit/VertexConfigTest.php`:
```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class VertexConfigTest extends TestCase
{
    public function test_vertex_config_has_expected_defaults(): void
    {
        $config = require __DIR__.'/../../config/services.php';

        $this->assertSame('asia-southeast1', $config['vertex']['location']);
        $this->assertSame('gemini-2.0-flash', $config['vertex']['chat_model']);
        $this->assertSame('gemini-embedding-001', $config['vertex']['embed_model']);
        $this->assertSame(1536, $config['vertex']['embed_dimensions']);
    }
}
```

- [ ] **Step 3: Run test to verify it fails**

Run: `php artisan test --filter=VertexConfigTest`
Expected: FAIL — `Undefined array key "vertex"`.

- [ ] **Step 4: Add the config block**

In `config/services.php`, add this entry to the returned array (next to `'gemini'`):
```php
'vertex' => [
    'project_id'       => env('GOOGLE_CLOUD_PROJECT'),
    'location'         => env('VERTEX_LOCATION', 'asia-southeast1'),
    'chat_model'       => env('VERTEX_CHAT_MODEL', 'gemini-2.0-flash'),
    'embed_model'      => env('VERTEX_EMBED_MODEL', 'gemini-embedding-001'),
    'embed_dimensions' => 1536,
],
```

- [ ] **Step 5: Add env docs**

In `.env.example`, below the existing Gemini block, add:
```dotenv
# ─── Vertex AI (AI / RAG) ──────────────────────────────────────────────────
# Auth via Application Default Credentials (ADC): on GCP the VM service account;
# locally run `gcloud auth application-default login` or set GOOGLE_APPLICATION_CREDENTIALS.
GOOGLE_CLOUD_PROJECT=
VERTEX_LOCATION=asia-southeast1
# GOOGLE_APPLICATION_CREDENTIALS=/path/to/service-account.json   # local dev only
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=VertexConfigTest`
Expected: PASS.

- [ ] **Step 7: Stage**

```bash
git add composer.json composer.lock config/services.php .env.example tests/Unit/VertexConfigTest.php
```

---

### Task 2: `VertexTokenProvider` (interface + ADC impl + binding + test fake)

**Files:**
- Create: `app/Services/Ai/VertexTokenProvider.php` (interface)
- Create: `app/Services/Ai/AdcVertexTokenProvider.php` (implementation)
- Modify: `app/Providers/AppServiceProvider.php` (bind interface → impl)
- Modify: `tests/TestCase.php` (bind a fake provider for every test)
- Test: `tests/Unit/AdcVertexTokenProviderTest.php`

**Interfaces:**
- Produces: `interface VertexTokenProvider { public function getToken(): string; }`
- Produces: `AdcVertexTokenProvider implements VertexTokenProvider` (constructor accepts optional `Google\Auth\FetchAuthTokenInterface $credentials` for testing).

- [ ] **Step 1: Write the interface**

`app/Services/Ai/VertexTokenProvider.php`:
```php
<?php

declare(strict_types=1);

namespace App\Services\Ai;

interface VertexTokenProvider
{
    /** Returns a valid OAuth2 access token for Vertex AI (scope cloud-platform). */
    public function getToken(): string;
}
```

- [ ] **Step 2: Write the failing test**

`tests/Unit/AdcVertexTokenProviderTest.php`:
```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ai\AdcVertexTokenProvider;
use Google\Auth\FetchAuthTokenInterface;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AdcVertexTokenProviderTest extends TestCase
{
    public function test_it_returns_the_access_token_and_caches_it(): void
    {
        Cache::flush();
        $calls = 0;
        $creds = new class($calls) implements FetchAuthTokenInterface {
            public function __construct(public int &$calls) {}
            public function fetchAuthToken(?callable $httpHandler = null): array
            {
                $this->calls++;

                return ['access_token' => 'abc123', 'expires_in' => 3600];
            }
            public function getCacheKey() { return 'x'; }
            public function getLastReceivedToken() { return null; }
        };

        $provider = new AdcVertexTokenProvider($creds);

        $this->assertSame('abc123', $provider->getToken());
        $this->assertSame('abc123', $provider->getToken()); // second call hits cache
        $this->assertSame(1, $calls); // underlying credentials fetched only once
    }
}
```

- [ ] **Step 3: Run test to verify it fails**

Run: `php artisan test --filter=AdcVertexTokenProviderTest`
Expected: FAIL — class `AdcVertexTokenProvider` not found.

- [ ] **Step 4: Write the implementation**

`app/Services/Ai/AdcVertexTokenProvider.php`:
```php
<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiServiceUnavailableException;
use Google\Auth\ApplicationDefaultCredentials;
use Google\Auth\FetchAuthTokenInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdcVertexTokenProvider implements VertexTokenProvider
{
    private const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    private const CACHE_KEY = 'vertex:access_token';

    public function __construct(private ?FetchAuthTokenInterface $credentials = null) {}

    public function getToken(): string
    {
        // Tokens live ~1h; cache for 50 min to stay comfortably inside that window.
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(50), function (): string {
            try {
                $creds = $this->credentials ?? ApplicationDefaultCredentials::getCredentials(self::SCOPE);
                $token = $creds->fetchAuthToken();
            } catch (Throwable $e) {
                Log::error('[AI] vertex token fetch failed', ['error' => $e->getMessage()]);

                throw new AiServiceUnavailableException;
            }

            if (empty($token['access_token'])) {
                Log::error('[AI] vertex token fetch returned no access_token');

                throw new AiServiceUnavailableException;
            }

            return $token['access_token'];
        });
    }
}
```

- [ ] **Step 5: Bind interface → impl**

In `app/Providers/AppServiceProvider.php` `register()`, add:
```php
$this->app->singleton(
    \App\Services\Ai\VertexTokenProvider::class,
    \App\Services\Ai\AdcVertexTokenProvider::class,
);
```

- [ ] **Step 6: Make every test use a fake token (no real ADC)**

In `tests/TestCase.php`, add a `setUp` that binds a fake (merge into the class body):
```php
use App\Services\Ai\VertexTokenProvider;

protected function setUp(): void
{
    parent::setUp();

    $this->app->instance(VertexTokenProvider::class, new class implements VertexTokenProvider {
        public function getToken(): string { return 'test-token'; }
    });
}
```

- [ ] **Step 7: Run test to verify it passes**

Run: `php artisan test --filter=AdcVertexTokenProviderTest`
Expected: PASS.

- [ ] **Step 8: Stage**

```bash
git add app/Services/Ai/VertexTokenProvider.php app/Services/Ai/AdcVertexTokenProvider.php \
        app/Providers/AppServiceProvider.php tests/TestCase.php tests/Unit/AdcVertexTokenProviderTest.php
```

---

### Task 3: `VertexClient` (generateContent + embed)

**Files:**
- Create: `app/Services/Ai/VertexClient.php`
- Test: `tests/Unit/VertexClientTest.php`

**Interfaces:**
- Consumes: `VertexTokenProvider::getToken()` (Task 2); config `services.vertex.*` (Task 1).
- Produces:
  - `VertexClient::generateContent(string $model, array $payload, int $timeout = 30): \Illuminate\Http\Client\Response`
  - `VertexClient::embed(string $text, int $dimensions, string $taskType): array` (float[]; throws `AiServiceUnavailableException` on failure)

- [ ] **Step 1: Write the failing test**

`tests/Unit/VertexClientTest.php`:
```php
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=VertexClientTest`
Expected: FAIL — class `VertexClient` not found.

- [ ] **Step 3: Write the implementation**

`app/Services/Ai/VertexClient.php`:
```php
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=VertexClientTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Stage**

```bash
git add app/Services/Ai/VertexClient.php tests/Unit/VertexClientTest.php
```

---

### Task 4: Migrate `GenerateEmbedding` to Vertex `:predict`

**Files:**
- Modify: `app/Actions/GenerateEmbedding.php`
- Modify: `tests/Feature/Ai/ProcessOutboxEventsTest.php` (fake `:predict` instead of `:embedContent`)
- (No change needed in `app/Actions/ProcessOutboxEvents.php` — it calls `execute($chunk)` and the new `$taskType` defaults to `RETRIEVAL_DOCUMENT`.)

**Interfaces:**
- Consumes: `VertexClient::embed()` (Task 3).
- Produces: `GenerateEmbedding::execute(string $text, string $taskType = 'RETRIEVAL_DOCUMENT'): array`. Keeps consts `MODEL='gemini-embedding-001'`, `DIMENSIONS=1536`.

- [ ] **Step 1: Update the test fake first**

In `tests/Feature/Ai/ProcessOutboxEventsTest.php`, replace each embedding fake. Change the success fakes from:
```php
'*embedContent*' => Http::response(['embedding' => ['values' => array_fill(0, GenerateEmbedding::DIMENSIONS, 0.01)]], 200),
```
to:
```php
'*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, GenerateEmbedding::DIMENSIONS, 0.01)]]]], 200),
```
And change the failure fake from `'*embedContent*' => Http::response(['error' => ['message' => 'invalid api key']], 500)` to `'*:predict' => Http::response(['error' => ['message' => 'invalid api key']], 500)`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ProcessOutboxEventsTest`
Expected: FAIL — current `GenerateEmbedding` still calls `embedContent` (no fake matches → real call attempted / unexpected).

- [ ] **Step 3: Rewrite `GenerateEmbedding`**

`app/Actions/GenerateEmbedding.php` (full file):
```php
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ProcessOutboxEventsTest`
Expected: PASS.

- [ ] **Step 5: Stage**

```bash
git add app/Actions/GenerateEmbedding.php tests/Feature/Ai/ProcessOutboxEventsTest.php
```

---

### Task 5: Migrate `ChatbotService` to `VertexClient` (+ `RETRIEVAL_QUERY`)

**Files:**
- Modify: `app/Services/ChatbotService.php`
- Modify: `tests/Feature/Ai/ChatTest.php` (fake `:predict` for embeddings; `generateContent` fake unchanged)

**Interfaces:**
- Consumes: `VertexClient::generateContent()` (Task 3), `GenerateEmbedding::execute($text, 'RETRIEVAL_QUERY')` (Task 4).

- [ ] **Step 1: Update the test fakes**

In `tests/Feature/Ai/ChatTest.php`:
- In `fakeEmbedding()`, change `'*embedContent*' => Http::response(['embedding' => ['values' => array_fill(0, 8, 0.01)]], 200)` to `'*:predict' => Http::response(['predictions' => [['embeddings' => ['values' => array_fill(0, 8, 0.01)]]]], 200)`.
- In `test_chat_returns_reply_and_sources_when_context_found`, change the `'*embedContent*'` line to the same `'*:predict'` predictions shape. Leave the `'*generateContent*'` fake as-is.
- In `test_chat_fails_when_gemini_embedding_service_unavailable`, change `'*embedContent*' => Http::response(['error' => ['message' => 'invalid api key']], 500)` to `'*:predict' => Http::response(['error' => ['message' => 'invalid api key']], 500)`.
- In `test_a_failed_completion_does_not_consume_the_budget`, change the `'*embedContent*'` success line to the `'*:predict'` predictions shape.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ChatTest`
Expected: FAIL — `ChatbotService::generateReply` still posts to `generativelanguage` with `x-goog-api-key`.

- [ ] **Step 3: Edit `ChatbotService`**

In `app/Services/ChatbotService.php`:

(a) Remove the `MODEL` const line (`public const MODEL = 'gemini-2.0-flash';`) and the `Http`/`config` usage in `generateReply`. Add `VertexClient` to the constructor:
```php
use App\Services\Ai\VertexClient;

public function __construct(
    private readonly GenerateEmbedding $generateEmbedding,
    private readonly RetrieveContext $retrieveContext,
    private readonly VertexClient $vertex,
) {}
```

(b) In `chat()`, pass the query task type — change `$embedding = $this->generateEmbedding->execute($message);` to:
```php
$embedding = $this->generateEmbedding->execute($message, 'RETRIEVAL_QUERY');
```

(c) Replace the body of `generateReply()` HTTP section. Keep `$systemInstruction` as-is, then:
```php
$response = $this->vertex->generateContent(config('services.vertex.chat_model'), [
    'systemInstruction' => [
        'parts' => [['text' => $systemInstruction]],
    ],
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => $message]]],
    ],
    'generationConfig' => [
        'maxOutputTokens' => 500,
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
```
Remove the now-unused `use Illuminate\Support\Facades\Http;` if nothing else uses it (the budget code uses `Cache`/`Log`, not `Http`).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ChatTest`
Expected: PASS (all chat tests).

- [ ] **Step 5: Stage**

```bash
git add app/Services/ChatbotService.php tests/Feature/Ai/ChatTest.php
```

---

### Task 6: Migrate `ProductDescriptionGenerator`

**Files:**
- Modify: `app/Services/ProductDescriptionGenerator.php`
- Modify: `tests/Feature/Admin/ProductSeoTest.php` (fake `*:generateContent` instead of `*generativelanguage*`)

**Interfaces:**
- Consumes: `VertexClient::generateContent()` (Task 3).

- [ ] **Step 1: Update the test fakes**

In `tests/Feature/Admin/ProductSeoTest.php`, change both `'*generativelanguage*'` fake keys to `'*:generateContent'` (keep the same response bodies — success JSON and the `500` boom case).

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ProductSeoTest`
Expected: FAIL — generator still posts to `generativelanguage` with `x-goog-api-key`.

- [ ] **Step 3: Edit `ProductDescriptionGenerator`**

In `app/Services/ProductDescriptionGenerator.php`:
- Remove `public const MODEL = 'gemini-2.0-flash';` and `use Illuminate\Support\Facades\Http;`.
- Add constructor injection:
```php
use App\Services\Ai\VertexClient;

public function __construct(private readonly VertexClient $vertex) {}
```
- Replace the `$response = Http::withHeaders(...)->post(...)` call with (payload body unchanged):
```php
$response = $this->vertex->generateContent(config('services.vertex.chat_model'), [
    'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => "Thông tin sản phẩm:\n{$factText}"]]],
    ],
    'generationConfig' => [
        'temperature' => 0.7,
        'maxOutputTokens' => 1200,
        'responseMimeType' => 'application/json',
        'responseSchema' => [
            'type' => 'OBJECT',
            'properties' => [
                'description' => ['type' => 'STRING'],
                'meta_title' => ['type' => 'STRING'],
                'meta_description' => ['type' => 'STRING'],
                'focus_keyword' => ['type' => 'STRING'],
            ],
            'required' => ['description', 'meta_title', 'meta_description', 'focus_keyword'],
        ],
    ],
], timeout: 30);
```
Leave the `$response->failed()` handling, JSON parsing, and return block unchanged.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ProductSeoTest`
Expected: PASS.

- [ ] **Step 5: Stage**

```bash
git add app/Services/ProductDescriptionGenerator.php tests/Feature/Admin/ProductSeoTest.php
```

---

### Task 7: Backfill artisan command (re-embed catalog after cutover)

**Files:**
- Create: `app/Console/Commands/BackfillEmbeddings.php`
- Test: `tests/Feature/Ai/BackfillEmbeddingsTest.php`

**Interfaces:**
- Produces: `php artisan ai:backfill-embeddings` — enqueues a pending `OutboxEvent` for every active product and every approved review, which `ProcessOutboxEvents` then embeds via Vertex.

**Why:** the API key was always rejected, so the `embeddings` table is presumed empty. Without re-embedding, the chatbot always returns the no-context fallback. This command does **not** call Vertex itself — it just creates outbox rows; the existing scheduler processes them (rate-limited by batch size).

- [ ] **Step 1: Write the failing test**

`tests/Feature/Ai/BackfillEmbeddingsTest.php`:
```php
<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\OutboxEventStatus;
use App\Models\OutboxEvent;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackfillEmbeddingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_enqueues_a_pending_outbox_event_for_each_active_product(): void
    {
        $active = Product::factory()->create(['status' => 'active']);
        Product::factory()->create(['status' => 'archived']);

        $this->artisan('ai:backfill-embeddings')->assertSuccessful();

        $this->assertDatabaseHas('outbox_events', [
            'entity_type' => 'product',
            'entity_id'   => $active->id,
            'status'      => OutboxEventStatus::Pending->value,
        ]);
        // archived product is not enqueued
        $this->assertSame(1, OutboxEvent::where('entity_type', 'product')->count());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=BackfillEmbeddingsTest`
Expected: FAIL — command `ai:backfill-embeddings` not found.

- [ ] **Step 3: Write the command**

`app/Console/Commands/BackfillEmbeddings.php`:
```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EventType;
use App\Models\OutboxEvent;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Console\Command;

class BackfillEmbeddings extends Command
{
    protected $signature = 'ai:backfill-embeddings';

    protected $description = 'Enqueue outbox events to (re)generate embeddings for active products and approved reviews.';

    public function handle(): int
    {
        $products = 0;
        Product::query()->active()->select('id')->chunkById(200, function ($chunk) use (&$products) {
            foreach ($chunk as $product) {
                OutboxEvent::create([
                    'entity_type' => 'product',
                    'entity_id'   => $product->id,
                    'event_type'  => EventType::Updated->value,
                ]);
                $products++;
            }
        });

        $reviews = 0;
        Review::query()->where('status', 'approved')->select('id')->chunkById(200, function ($chunk) use (&$reviews) {
            foreach ($chunk as $review) {
                OutboxEvent::create([
                    'entity_type' => 'review',
                    'entity_id'   => $review->id,
                    'event_type'  => EventType::Updated->value,
                ]);
                $reviews++;
            }
        });

        $this->info("Enqueued {$products} product(s) and {$reviews} review(s) for embedding. The scheduler will process them.");

        return self::SUCCESS;
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=BackfillEmbeddingsTest`
Expected: PASS.

- [ ] **Step 5: Stage**

```bash
git add app/Console/Commands/BackfillEmbeddings.php tests/Feature/Ai/BackfillEmbeddingsTest.php
```

---

### Task 8: Remove the dead Gemini config + update docs

**Files:**
- Modify: `config/services.php` (remove `gemini` block)
- Modify: `.env.example` (remove Gemini block)
- Modify: `docs/11-ai-rag.md`
- Modify: `docs/decisions-pending.md`

**Interfaces:**
- Consumes: nothing — by now no code references `services.gemini`. (Verify with grep in Step 1.)

- [ ] **Step 1: Verify nothing references the old config**

Run: `grep -rn "services.gemini\|GEMINI_API_KEY\|GEMINI_BASE_URL\|x-goog-api-key\|embedContent\|generativelanguage" app config | grep -v vendor`
Expected: **no matches in `app/` or `config/`** except the `gemini` block in `config/services.php` you are about to delete. (If any `app/` match remains, a prior task is incomplete — fix before continuing.)

- [ ] **Step 2: Delete the Gemini config block**

In `config/services.php`, remove the entire `'gemini' => [ ... ]` entry.

- [ ] **Step 3: Delete the Gemini env block**

In `.env.example`, remove the `# ─── Google Gemini (AI / RAG) ───` block (the comment lines + `GEMINI_API_KEY=` + `GEMINI_BASE_URL=`).

- [ ] **Step 4: Update `docs/11-ai-rag.md`**

Update the header **Provider** line and the Embedding/Prompt sections to describe Vertex AI:
- Provider: **Vertex AI** (`{location}-aiplatform.googleapis.com`), auth **OAuth2 via ADC** (`google/auth`), config `services.vertex.*`. No SDK for the model calls (raw `Http`), token via `VertexTokenProvider`.
- Embedding: model `gemini-embedding-001`, endpoint **`:predict`**, body `{instances:[{content,task_type}],parameters:{outputDimensionality:1536}}`, vector at `predictions.0.embeddings.values`, `task_type` `RETRIEVAL_DOCUMENT`/`RETRIEVAL_QUERY`.
- Prompt/LLM: `gemini-2.0-flash` via `:generateContent` through `VertexClient` (body unchanged).
- Testing: fake `VertexTokenProvider` in `Tests\TestCase` + `Http::fake('*:predict'/'*:generateContent')`.
- Add a short **Backfill** note pointing to `php artisan ai:backfill-embeddings`.

- [ ] **Step 5: Update `docs/decisions-pending.md`**

- Change the "Embedding model" row note to: provider **Vertex AI** (`gemini-embedding-001`, 1536-dim) via OAuth/ADC; the AI Studio API-key path is closed for this GCP project (`401 ACCESS_TOKEN_TYPE_UNSUPPORTED`).
- Mark the "provider" open question as **closed: Vertex AI**.

- [ ] **Step 6: Run the full AI suite + config test**

Run: `php artisan test --filter=Ai && php artisan test --filter=ProductSeoTest && php artisan test --filter=VertexConfigTest`
Expected: all green.

- [ ] **Step 7: Stage**

```bash
git add config/services.php .env.example docs/11-ai-rag.md docs/decisions-pending.md
```

> **Report note for the user (not auto-edited):** `NestifyBaoCao_v2.docx` — if the AI provider (Gemini → Vertex AI) should be reflected in the report, add it manually.

---

## Final verification (after all tasks)

- [ ] Run the whole suite: `php artisan test` → all green.
- [ ] `grep -rn "x-goog-api-key\|generativelanguage\|GEMINI_API_KEY" app config tests | grep -v vendor` → no matches.
- [ ] Confirm staged file set is complete (`git status`), **do not commit**.

## Prod cutover runbook (operator — full GCP project access)

1. `gcloud services enable aiplatform.googleapis.com --project <PROJECT>`
2. Grant the VM's service account `roles/aiplatform.user`.
3. Set prod env: `GOOGLE_CLOUD_PROJECT=<PROJECT>`, `VERTEX_LOCATION=asia-southeast1`; remove `GEMINI_API_KEY`/`GEMINI_BASE_URL`.
4. Deploy the new image (with `google/auth` in `vendor/`); `docker exec nestify_app php artisan config:clear`.
5. Diagnostic — expect `STATUS=200`:
   ```bash
   docker exec nestify_app php artisan tinker --execute='app(\App\Services\Ai\VertexClient::class)->embed("ping",1536,"RETRIEVAL_QUERY"); echo "OK".PHP_EOL;'
   ```
6. `docker exec nestify_app php artisan ai:backfill-embeddings` → wait for the scheduler → verify `SELECT count(*) FROM embeddings;` > 0 → test a real chat.
