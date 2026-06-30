# Vertex AI Migration — Design Spec

> **Date:** 2026-06-28
> **Status:** Approved (design) — pending implementation plan
> **Repo:** `Nestify-Furniture-e-commerce-backend`
> **Supersedes auth model in:** [`docs/11-ai-rag.md`](../../11-ai-rag.md)

## Problem

The AI/RAG feature (embeddings + chatbot + product-description generation) calls the **Google AI Studio / Generative Language API** (`generativelanguage.googleapis.com/v1beta`) authenticating with an API key in the `x-goog-api-key` header.

In production this fails. Diagnosed on the prod GCP VM (`asia-southeast1`, Singapore) via a direct call to `…/models/gemini-embedding-001:embedContent`:

```
STATUS = 401
reason  = ACCESS_TOKEN_TYPE_UNSUPPORTED
message = "Request had invalid authentication credentials.
           Expected OAuth 2 access token, login cookie or other valid authentication credential."
```

- The configured `GEMINI_API_KEY` is **53 chars and does not start with `AIza`** → not a valid AI Studio key.
- A valid AI Studio key **cannot be created** for this project/org (only OAuth is offered).
- Therefore the API-key path to the Generative Language API is closed; Google explicitly requires **OAuth 2**.

This is **not** a region issue (Singapore is supported), **not** quota, **not** model availability — it is the **authentication method**. Every chat request fails at the first external call (embedding), surfacing to the client as `503 AI_SERVICE_UNAVAILABLE` (the masking is intentional).

## Decision

Migrate all AI calls from the Generative Language API (API key) to **Vertex AI** (`{location}-aiplatform.googleapis.com`) authenticated with an **OAuth 2 access token via Application Default Credentials (ADC)**. Models, dimensions, and request bodies stay as close to current as possible to minimise blast radius.

- **Region:** `asia-southeast1` (same as the VM → low latency, supported).
- **Models (unchanged):** chat `gemini-2.0-flash`, embedding `gemini-embedding-001` at **1536 dims** → **no DB schema change** (`embeddings.embedding vector(1536)` stays).
- **Auth (prod):** ADC via the VM's attached service account — **no key file on disk**.
- **Auth (local dev):** `gcloud auth application-default login` or a service-account JSON via `GOOGLE_APPLICATION_CREDENTIALS`. If unset, real AI calls fail locally; tests never call GCP (they fake the token + HTTP).

Rejected alternatives: keep AI Studio with a valid key (impossible — no `AIza` key obtainable); switch provider to OpenAI/Anthropic (churn — team just moved off OpenAI 2026-06, and embeddings would change dimension → full re-embed); egress proxy through a supported region (fragile, not prod-grade).

## Architecture

Introduce a thin Vertex client so the one genuinely new concern (OAuth token from ADC + caching) lives in a single, testable place. The three existing call sites become thin consumers.

### New units

**`app/Services/Ai/VertexTokenProvider.php`** — interface + ADC implementation.
- `getToken(): string` — returns a valid OAuth access token (scope `https://www.googleapis.com/auth/cloud-platform`).
- Implementation uses the **`google/auth`** Composer package (`ApplicationDefaultCredentials::getCredentials(scope)` → `fetchAuthToken()`).
- Caches the token in Laravel `Cache` keyed `vertex:access_token`, TTL = `expires_in - 60s`.
- Interface exists so tests bind a fake returning a static string (no network, no real creds).

**`app/Services/Ai/VertexClient.php`** — single entry point for Vertex calls.
- Constructed with `VertexTokenProvider` + config (project id, location, models).
- `baseUrl()` → `https://{location}-aiplatform.googleapis.com/v1/projects/{project}/locations/{location}/publishers/google/models`.
- `generateContent(string $model, array $payload): \Illuminate\Http\Client\Response` — POSTs `{baseUrl}/{model}:generateContent` with `Authorization: Bearer {token}`.
- `embed(string $text, int $dimensions, string $taskType): array` — POSTs `{baseUrl}/{embedModel}:predict`, returns the `float[]` vector (throws on failure).
- On `$response->failed()` the callers (not the client) decide to throw `AiServiceUnavailableException`; the client just performs the HTTP call and returns the `Response` (for generateContent) / parsed vector (for embed). Keep current logging of status + body.

### Refactored call sites

- **`app/Actions/GenerateEmbedding.php`** → delegates to `VertexClient::embed($text, 1536, $taskType)`. Drops the raw `Http::post` + `x-goog-api-key`. Returns `float[]` as today. On empty/failed → `AiServiceUnavailableException` (unchanged contract).
- **`app/Services/ChatbotService.php` `generateReply()`** → `VertexClient::generateContent($chatModel, $payload)`; same payload (`systemInstruction`/`contents`/`generationConfig`), same response parse (`candidates.0.content.parts.0.text`), same `AiServiceUnavailableException` on failure + budget refund. `MODEL` const moves to config.
- **`app/Services/ProductDescriptionGenerator.php`** → `VertexClient::generateContent($chatModel, $payload)`. Same parse.

### Embedding request shape (the one body that changes)

Vertex embeddings use `:predict`, not `:embedContent`:

```jsonc
// POST …/models/gemini-embedding-001:predict
{
  "instances": [
    { "content": "<text>", "task_type": "RETRIEVAL_DOCUMENT" }  // or RETRIEVAL_QUERY for the chat query
  ],
  "parameters": { "outputDimensionality": 1536 }
}
// response → predictions[0].embeddings.values  (float[1536])
```

- `task_type`: `RETRIEVAL_DOCUMENT` when indexing (`ProcessOutboxEvents`), `RETRIEVAL_QUERY` when embedding the user's chat question (`ChatbotService`). Improves retrieval relevance; Vertex supports it. `GenerateEmbedding::execute` gains a `$taskType` parameter (default `RETRIEVAL_DOCUMENT`).
- Single input per request (model limit) — matches current "no batch" behaviour.
- Normalisation: cosine ranking (`<=>` in pgvector) is invariant to vector magnitude, so the 1536-dim non-normalised vectors rank identically; no normalisation needed for correctness.

### Config

`config/services.php` — add:

```php
'vertex' => [
    'project_id'  => env('GOOGLE_CLOUD_PROJECT'),
    'location'    => env('VERTEX_LOCATION', 'asia-southeast1'),
    'chat_model'  => env('VERTEX_CHAT_MODEL', 'gemini-2.0-flash'),
    'embed_model' => env('VERTEX_EMBED_MODEL', 'gemini-embedding-001'),
    'embed_dimensions' => 1536,
],
```

`.env.example` — replace the Gemini block with Vertex vars (`GOOGLE_CLOUD_PROJECT`, `VERTEX_LOCATION`, optional `GOOGLE_APPLICATION_CREDENTIALS` for local). The old `services.gemini` block + `GEMINI_API_KEY`/`GEMINI_BASE_URL` are removed (no fallback — the AI Studio path is dead for this project; keeping it is YAGNI).

## Data flow (unchanged except provider)

```
Admin edits product → outbox_events(pending)
  → ProcessOutboxEvents → GenerateEmbedding → VertexClient::embed(RETRIEVAL_DOCUMENT) → predictions.embeddings.values
  → UPSERT embeddings (vector 1536)

POST /api/ai/chat → ChatbotService
  → GenerateEmbedding(RETRIEVAL_QUERY) → RetrieveContext (pgvector cosine, threshold 0.4)
  → if empty → "Tôi không có thông tin này." (no LLM)
  → else VertexClient::generateContent(gemini-2.0-flash) → reply + sources
```

## Embedding backfill (consequence of the outage)

Because the API key was always rejected, **assume the `embeddings` table is empty or stale** — embedding generation never succeeded in prod. After cutover, embeddings must be (re)generated or the chatbot always returns the no-context fallback.

- Provide/confirm a backfill path: re-queue outbox events for active products (and approved reviews) so `ProcessOutboxEvents` regenerates embeddings via Vertex. Either an artisan command (e.g. re-emit outbox rows) or reuse existing observers by touching records.
- Rate-limit the backfill to stay within Vertex quota.
- Verify post-backfill: `SELECT count(*) FROM embeddings;` > 0 and a known query returns context.

## Error handling

Unchanged semantics:
- Any Vertex failure → `AiServiceUnavailableException` → `503 AI_SERVICE_UNAVAILABLE` to client; budget refunded (chat).
- Log status + response body on failure (keep current `[AI] … request failed` logs — they now carry Vertex errors, which is exactly how this bug was found).
- Token fetch failure (ADC misconfigured) → also `AiServiceUnavailableException` (don't leak infra detail to client), logged distinctly (`[AI] vertex token fetch failed`).

## Testing

- **No real GCP calls.** Bind a fake `VertexTokenProvider` (returns `'test-token'`) in the test service container.
- `Http::fake()` on `*aiplatform.googleapis.com*`:
  - `*:generateContent` → canned `candidates` response.
  - `*:predict` → canned `predictions[0].embeddings.values`.
- Update existing tests:
  - `tests/Feature/Ai/ChatTest.php` — fake URLs `generativelanguage`→`aiplatform`; helper `fakeEmbedding()` returns `:predict` shape.
  - `tests/Feature/Ai/ProcessOutboxEventsTest.php` — same fake migration.
  - `tests/Feature/Admin/ProductSeoTest.php` — `ProductDescriptionGenerator` fake → aiplatform `:generateContent`.
  - `tests/Feature/Ai/RetrieveContextTest.php` — unaffected (pgvector-gated, no provider call).
- New unit test: `VertexClient` builds the correct URL/body and parses responses; `VertexTokenProvider` caches (assert second call doesn't refetch — fake the underlying credentials).

## Docs to update (with the implementation, not now)

- `docs/11-ai-rag.md` — provider section, endpoints, auth (ADC), embedding `:predict` shape, `task_type`.
- `docs/decisions-pending.md` — record decision: provider = Vertex AI + ADC (close the "provider" open question), note backfill.
- `docs/14-workflows.md` — only if the request flow description references the provider.
- `.env.example` — Vertex vars.
- **Report `NestifyBaoCao_v2.docx` is NOT auto-edited** — note for the user if the provider change should appear there.

## Prod runbook (operator steps, full GCP project access required)

1. `gcloud services enable aiplatform.googleapis.com --project <PROJECT>`
2. Grant the VM's service account `roles/aiplatform.user` (Project IAM).
3. Set prod env: `GOOGLE_CLOUD_PROJECT=<PROJECT>`, `VERTEX_LOCATION=asia-southeast1`. Remove `GEMINI_API_KEY`/`GEMINI_BASE_URL`.
4. Deploy new image (`composer require google/auth` baked in); `php artisan config:clear` (or rebuild config cache).
5. Run the diagnostic (embed `:predict` via `VertexClient`) → expect `STATUS=200`.
6. Backfill embeddings; verify `embeddings` count > 0 and a real chat returns context.

## Out of scope

- Switching chat/embedding models or dimensions.
- Batching embeddings.
- Token-aware chunking, recency re-rank, global token-cost budget (already deferred in `decisions-pending.md`).
- Provider-switch abstraction (interface + multiple drivers) — YAGNI; AI Studio is dead for this project.

## Success criteria

- Prod embedding + chat calls return `200` from Vertex; `/api/ai/chat` returns real replies with sources for in-catalog questions and the fixed fallback otherwise.
- Full BE test suite green with all AI tests faking Vertex (no network).
- No `GEMINI_API_KEY` anywhere; no service-account key file on prod.
- `embeddings` table populated after backfill.
