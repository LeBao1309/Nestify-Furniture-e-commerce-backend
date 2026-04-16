# 08 — Security

> **Status:** Reference baseline. Security holes found → fix first, PR second.
> **Last updated:** 2026-04-16
> **See also:** [`06-api.md`](06-api.md), [`10-deployment.md`](10-deployment.md).

---

## Authentication

- **Driver:** Laravel Sanctum, personal access token (PAT).
- **Token TTL:** 30 days. Re-login to refresh.
- **Token abilities:** set to user's permission slugs at issue time → token scope ≤ user scope.
- **Storage:** client-side (React SPA localStorage). Server NEVER stores plaintext token — only hashed (Sanctum default).
- **Revoke:** `POST /api/auth/logout` revokes current token; admin endpoint can revoke all tokens of a user (blunt hammer for compromised accounts).

### Password policy

- Min length: **10 chars**.
- Hash: **bcrypt cost 12** (Laravel default increased from 10).
- Reject top-1000 common passwords list (check in `Password` rule via custom validator).
- **No forced rotation** (rotation trains users into `Password1 → Password2` — worse security).

### Email verification

- Signed URL, **60-min TTL**, one-time use (invalidated on consume).
- Middleware `verified` guards endpoints that require it.

### Password reset

- Token hashed in DB (`password_reset_tokens` table, Laravel default).
- **60-min TTL**, invalidated on use.
- Rate-limited: 3/hour per email (see below).

---

## Authorization

Three layers, any can deny:

1. **Middleware** `check.permission:<slug>` — coarse (has permission or not).
2. **Policy** — fine (owns resource, resource in correct state).
3. **Action** — business rule (verified purchase, stock available).

Example for `POST /api/products/{id}/reviews`:

1. Middleware: `auth:sanctum` + `verified`.
2. Policy: not applicable (creating own review).
3. Action `VerifiedPurchaseCheck::execute($userId, $productId)` → throws if no matching order.

---

## Rate limiting

Laravel `RateLimiter::for(...)` in `bootstrap/app.php` (Laravel 13 way).

| Limiter name | Scope | Limit | Key |
|---|---|---|---|
| `api.guest` | Unauthed | 60/min | `ip` |
| `api.authed` | Authed | 120/min | `user_id` |
| `api.admin` | Admin | 600/min | `user_id` |
| `login` | Login attempt | 5/min | `ip + email` |
| `register` | Registration | 3/min | `ip` |
| `password-reset` | Forgot pw | 3/hour | `email` |
| `ai-chat-minute` | Chatbot per min | 10/min | `user_id` |
| `ai-chat-day` | Chatbot per day | 50/day | `user_id` |

Daily token budget additional (see `11-ai-rag.md`): `OPENAI_DAILY_TOKEN_BUDGET` tracked in Redis INCR counter keyed by date. Exceed → `429 AI_TOKEN_BUDGET_EXCEEDED`.

---

## CORS

`config/cors.php`:

```php
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [env('FRONTEND_URL')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Request-Id'],
    'max_age' => 600,
    'supports_credentials' => true,
];
```

**One origin only** (`FRONTEND_URL`). Don't use `*` even for "dev convenience".

---

## CSRF

API is stateless (bearer token), CSRF not applicable. Laravel 13's `PreventRequestForgery` middleware only engaged on `web` routes.

If later a stateful web route added (e.g., admin panel via Blade): keep the `/sanctum/csrf-cookie` endpoint wired; frontend fetches cookie before state-changing requests.

---

## Input validation

- **FormRequest on every state-changing endpoint.** No "shortcut" `$request->all()` in Services.
- **Never raw SQL with user input.** Eloquent or `DB::select` with parameter binding only.
- **Strip HTML** on free-text fields by default (`strip_tags` in mutator or FormRequest `prepareForValidation()`).
- **Reject `attributes` JSONB keys outside an allowlist** (applies to `products.attributes`, `product_variants.attributes`, `room_scene_items.metadata`). Schema validator per domain.

---

## PII rules

### NEVER log:
- Email address (full or partial)
- Phone number
- Physical address
- Payment info (card last4 is also PII — avoid)
- Session token / Sanctum token
- Password (even hashed)

### OK to log:
- User ID (numeric)
- Order ID
- Resource IDs
- Action verbs, durations, status transitions

### Enforcement:
- Redact middleware on request-log: replace known PII fields in request body with `[REDACTED]`.
- PR checklist: grep diff for `email`, `phone`, `password`, `token` in `Log::` calls.
- Sentry PII scrubber ON (`SENTRY_SEND_DEFAULT_PII=false`).

---

## Secrets management

- `.env` **never committed**. `.env.example` template (no values) committed.
- Production secrets in **Azure Key Vault**. Boot-time init script fetches into `.env` on VM.
- Rotate on suspicion: OpenAI key, PayOS key, Stripe key, Cloudinary secret, DB password.

---

## File upload

- **Never through Laravel server.** Cloudinary direct upload with signed URL.
- Signed URL TTL: **5 minutes**.
- Signed URL restricted to one `resource_type` (image / video / raw for `.glb`) per endpoint.
- Cloudinary webhook confirms upload → Laravel updates DB URL.
- Webhook HMAC verification mandatory (see below).

---

## Webhook signature verification

All external callbacks MUST verify HMAC signature.

### PayOS
- `POST /api/webhooks/payment/payos`
- Signature: `HMAC-SHA256(sorted_payload_json, PAYOS_CHECKSUM_KEY)`.
- Header: `x-payos-signature`.
- Reject if missing, wrong, or timestamp skew > 5 min.

### Stripe
- `POST /api/webhooks/payment/stripe`
- Signature: `Stripe-Signature` header verified via `Stripe\Webhook::constructEvent()`.
- Reject if signature invalid or event age > 5 min.

### Cloudinary
- `POST /api/webhooks/cloudinary`
- Signature: Cloudinary-specific (SHA-1 of sorted params + API secret).

**Failed verification** → `400 PAYMENT_SIGNATURE_INVALID` + log `payment.webhook.rejected` with reason.

---

## Security review checklist (per feature PR)

- [ ] **SQL injection**: no user input in raw SQL. All via Eloquent or parameter binding.
- [ ] **XSS**: no unescaped user content in JSON response (Laravel default escapes OK).
- [ ] **CSRF**: endpoint is API bearer-token → N/A; or `/sanctum/csrf-cookie` path covered.
- [ ] **IDOR**: every resource access checks Policy or `->where('user_id', auth()->id())`.
- [ ] **Authorization**: Middleware + Policy + Action all specified.
- [ ] **Rate limit**: endpoint attached to named limiter.
- [ ] **PII**: no email/phone/token in logs.
- [ ] **Secrets**: no key value in code or commit.

---

## Open questions

Đã close: Sanctum TTL, password policy, rate limits, PII rules. Còn open: MFA, session device tracking — xem [`decisions-pending.md`](decisions-pending.md).
