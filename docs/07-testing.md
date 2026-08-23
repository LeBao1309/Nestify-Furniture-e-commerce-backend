# 07 — Testing

> **Status:** Reference.
> **Last updated:** 2026-04-16

---

## Framework

**PHPUnit 12** qua Laravel test runner. Current tests are class-based PHPUnit tests; `composer.json` does
not currently require Pest:

```bash
php artisan test
# hoặc chạy PHPUnit trực tiếp trong container theo lệnh ở phần Guardrails
```

Viết test theo class kế thừa `Tests\TestCase`, method `test_*`, Laravel HTTP assertions và
`RefreshDatabase`, khớp suite hiện có. Không dùng `it(...)`/`describe(...)` trừ khi Pest được thêm vào
dependency trong một thay đổi riêng.

---

## Test pyramid

```
        ╱─────────╲
       ╱  Integr.  ╲     10%  — external adapters w/ fixtures
      ╱─────────────╲
     ╱    Feature    ╲   60%  — HTTP + DB, RefreshDatabase
    ╱─────────────────╲
   ╱       Unit        ╲ 30%  — Actions, DTOs, pure logic
  ╱_____________________╲
```

**NO end-to-end in BE repo.** Frontend repo owns E2E.

### Unit (`tests/Unit/`)

- Pure Actions, DTOs, value objects.
- **No DB, no HTTP, no external calls.**
- Fast (< 50 ms each).
- Example: `ReserveInventoryTest` with mocked query builder.

### Feature (`tests/Feature/`)

- HTTP request → response assertion.
- Uses `RefreshDatabase` trait (transaction rollback per test).
- Asserts status + envelope shape + DB state.
- Example: `POST /api/orders` creates order + reservation atomically.

### Integration (`tests/Integration/`)

- External adapters: Gemini, Cloudinary, PayOS.
- Uses recorded fixtures (Saloon-style or hand-rolled).
- Contract tests against sandbox endpoints — **off by default**, enable with `PAYMENT_TEST_INTEGRATION=1` env.
- Never run in CI.

---

## Test database

**Use real PostgreSQL, not SQLite.** SQLite doesn't support `pgvector`, `JSONB` operators, partial indexes, generated columns — all used in the schema.

### Config

`.env.testing`:

```
DB_DATABASE=furniture_test
QUEUE_CONNECTION=sync
CACHE_STORE=array
SESSION_DRIVER=array
MAIL_MAILER=array
```

`tests/TestCase.php` also forces `queue.default=sync` during test setup. This
keeps queued event listeners deterministic even when a local/container entrypoint
left a production-like `bootstrap/cache/config.php` behind. It affects tests only;
production workers continue to use the configured queue connection.

Bootstrap once:

```bash
docker compose exec db createdb -U furniture furniture_test
docker compose exec app php artisan migrate --env=testing
```

Per test: `RefreshDatabase` trait wraps each test in a DB transaction that rolls back.

### Seeded fixtures

`database/seeders/TestSeeder.php` — minimal dataset for feature tests (1 admin, 1 customer, 3 products, 1 voucher). Seeded in `TestCase::setUp()` when explicitly called.

---

## Factories

One per model, in `database/factories/`. Use state methods for non-default branches:

```php
User::factory()->admin()->create();
Order::factory()->paid()->for($user)->create();
Voucher::factory()->exhausted()->create();
Review::factory()->verifiedPurchase()->create();
```

Keep factory defaults minimal and valid. State methods compose: `->paid()->withVoucher()`.

---

## Coverage target

- **80% line coverage** overall.
- **100% on money-touching Actions**: `ReserveInventory`, `ApplyVoucher`, `SnapshotOrderData`, `ReleaseExpiredReservations`.
- **100% on Policies** (every rule × every role).

Generate:

```bash
docker compose exec app php artisan test --coverage --min=80
```

---

## What to test per layer

| Layer | Test what | Skip |
|---|---|---|
| Controller | HTTP contract (status + envelope shape), 1 happy + 1-2 error | Business logic (Service has it) |
| FormRequest | Edge-case validation rules | Trivial `required` |
| Service | Business rules, transaction integrity, error paths | Pure delegation |
| Action | Exhaustive (every branch, every race) | — |
| Model | Non-trivial scopes + accessors | Trivial relationships |
| Policy | Every rule × every role | — |
| Observer | Side effect triggers (outbox write, not the outbox worker) | — |
| Resource | Shape correctness (keys present, sensitive hidden) | |
| Middleware | Permission denial cases + request ID flow | — |

### Regression từ thiết bị thật

| Sự cố | Phạm vi tự động hóa | Kiểm tra runtime còn bắt buộc |
|---|---|---|
| Nút xác thực email hiển thị nhưng không nhấn được trong Mail trên iPhone | `EmailVerificationTest::test_verification_email_has_a_tappable_fallback_link_for_mobile_mail_clients` kiểm tra email có CTA và thẻ `<a>` fallback độc lập, URL `/verify-email?...`, tap target tối thiểu 44px | Gửi email mới từ bản deploy, chạm CTA và fallback trong Apple Mail trên iPhone; xác nhận Safari mở trang và API trả 200. Automated test không mô phỏng được hit-testing của Apple Mail. |

### Concurrency tests

For atomic UPDATEs (inventory, voucher):

```php
it('does not oversell under concurrent reserve', function () {
    $variant = ProductVariant::factory()->create(['stock_quantity' => 1, 'reserved_quantity' => 0]);

    $results = [];
    $pids = [];
    for ($i = 0; $i < 3; $i++) {
        if (($pid = pcntl_fork()) === 0) {
            try {
                (new ReserveInventory)->execute($variant->id, 1);
                exit(0);
            } catch (InsufficientStockException) {
                exit(1);
            }
        }
        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
        $results[] = pcntl_wexitstatus($status);
    }

    expect(array_sum($results))->toBe(2); // 1 success (0) + 2 failures (1)
});
```

Requires `pcntl` ext (already in Docker image per `02-tech-stack.md`).

The real row-lock regression suite is isolated in the `postgres-concurrency` group because the default PHPUnit
configuration uses SQLite for the fast suite. Run it against the disposable PostgreSQL test database:

```bash
docker compose exec db createdb -U furniture furniture_test # first run only
docker compose run --rm \
  -e DB_CONNECTION=pgsql -e DB_HOST=db -e DB_PORT=5432 \
  -e DB_DATABASE=furniture_test -e DB_USERNAME=furniture -e DB_PASSWORD=secret \
  app php artisan test --group=postgres-concurrency
```

The group forks two real PHP workers and verifies both cart quantity serialization and idempotent customer order
cancellation. Nó còn tranh chấp suất Flash Sale cuối cùng: đúng một checkout thắng, bên thua rollback sạch order,
payment, inventory reservation và allocation. It is skipped rather than emulated when the active driver is not
PostgreSQL or `pcntl` is unavailable.

---

## Fixtures for external services

### Gemini

Gemini được gọi trực tiếp qua Laravel `Http` client (không có SDK) → fake bằng `Http::fake()` khớp theo URL endpoint (`embedContent` / `generateContent`):

```php
use Illuminate\Support\Facades\Http;

Http::fake([
    '*embedContent*' => Http::response([
        'embedding' => ['values' => array_fill(0, 1536, 0.01)],
    ], 200),
    '*generateContent*' => Http::response([
        'candidates' => [[
            'content' => ['parts' => [['text' => 'Sản phẩm này làm từ gỗ sồi...']]],
        ]],
    ], 200),
]);
```

Pattern khớp theo URL nên không lệ thuộc base_url/model cụ thể. Xem `tests/Feature/Ai/ChatTest.php` (helper `fakeEmbedding()`) và `ProcessOutboxEventsTest.php`.

### PayOS

`PayosFakeGateway` in `tests/Fakes/`. Deterministic, returns fixed `tx_id`. Register in test service container:

```php
$this->app->bind(PaymentGateway::class, fn () => new PayosFakeGateway);
```

### Cloudinary

Fake signed URL generator — return `https://res.cloudinary.com/fake/<random>`. Never hits real API.

---

## CI gate

Every PR must pass:

1. `make lint` — Pint clean.
2. `make test` — Pest green with coverage ≥ 80%.
3. `php artisan migrate --pretend` — migrations syntactically valid.

GitHub Actions workflow YAML → see [`10-deployment.md`](10-deployment.md).

---

## Open questions

Đã close: PHPUnit 12 và test harness hiện hành. PostgreSQL test DB/coverage 80% là mục tiêu vận hành;
**Needs human confirmation:** CI hiện tại có thực sự chạy PostgreSQL và enforce ngưỡng coverage hay không.
