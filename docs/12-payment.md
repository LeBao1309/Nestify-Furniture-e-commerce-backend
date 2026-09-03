# 12 — Payment

> **Status:** Reference.
> **Last updated:** 2026-07-17
> **See also:** [`06-api.md`](06-api.md), [`08-security.md`](08-security.md).
>
> **2026-06-18:** Stripe đã được gỡ bỏ — chỉ còn PayOS. (Stripe `createSession` vốn là
> stub chưa implement, và dự án không có Stripe access.)

---

## Gateway strategy

**Single adapter:** PayOS (QR code + bank transfer, VND) — cổng thanh toán duy nhất.
Kiến trúc adapter (`PaymentGateway` interface + `PaymentGatewayRegistry`) vẫn giữ để dễ
thêm cổng khác sau này, nhưng hiện chỉ đăng ký PayOS ở boot.

---

## Adapter interface

```php
namespace App\Contracts;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * Driver slug used in route param + config.
     */
    public function slug(): string;

    /**
     * Create a payment session at the gateway.
     * Returns `['payment_url' => ..., 'transaction_id' => ...]`.
     *
     * @return array{payment_url: string, transaction_id: string}
     */
    public function createSession(Order $order, string $returnUrl): array;

    /**
     * Verify signature on the gateway's webhook callback.
     * Returns false on invalid signature.
     */
    public function verifyCallback(Request $request): bool;

    /**
     * Parse the verified callback into a normalized shape.
     *
     * @return array{transaction_id: string, order_id: int, status: string, amount: string}
     */
    public function extractTransactionData(Request $request): array;

    /** Query provider state when the asynchronous callback is delayed/lost. */
    public function fetchTransactionStatus(Order $order): ?array;
}
```

Implementations:

- `App\Services\Payment\PayOsGateway`

Resolved via `PaymentGatewayRegistry` keyed by `slug()`.

---

## Config

`.env`:

```
PAYMENT_GATEWAYS=payos

PAYOS_CLIENT_ID=
PAYOS_API_KEY=
PAYOS_CHECKSUM_KEY=
PAYOS_RETURN_URL=${FRONTEND_URL}/checkout/return
PAYOS_CANCEL_URL=${FRONTEND_URL}/checkout/cancel
```

`config/payment.php`:

```php
return [
    'drivers' => explode(',', env('PAYMENT_GATEWAYS', 'payos')),

    'payos' => [
        'client_id'    => env('PAYOS_CLIENT_ID'),
        'api_key'      => env('PAYOS_API_KEY'),
        'checksum_key' => env('PAYOS_CHECKSUM_KEY'),
        'return_url'   => env('PAYOS_RETURN_URL'),
        'cancel_url'   => env('PAYOS_CANCEL_URL'),
    ],
];
```

---

## Order → Payment flow

```mermaid
sequenceDiagram
    actor Customer
    participant FE as Frontend SPA
    participant App as Laravel App
    participant GW as Gateway (PayOS)
    participant DB as DB

    Customer->>FE: Checkout
    FE->>App: POST /api/orders (cart + address + voucher)
    App->>DB: BEGIN TX
    App->>DB: ReserveInventory (atomic)
    App->>DB: ApplyVoucher (atomic)
    App->>DB: INSERT order (pending_payment) + items + snapshot
    App->>DB: COMMIT TX
    App-->>FE: 201 {order_id}

    FE->>App: POST /api/orders/{id}/payment-session {gateway, return_url}
    App->>GW: createSession(order, returnUrl)
    GW-->>App: {payment_url, transaction_id}
    App-->>FE: {payment_url, gateway, expires_at}

    FE->>Customer: Redirect to gateway
    Customer->>GW: Pays
    GW->>App: POST /api/webhooks/payment/{driver}
    App->>App: verifyCallback (signature check)
    App->>DB: BEGIN TX
    App->>DB: UPDATE payments SET status='success'
    App->>DB: UPDATE orders SET status='paid'
    App->>DB: COMMIT TX
    App-->>GW: 200 OK
    App->>App: Dispatch OrderPaid event → send email
```

---

## State machine

```mermaid
stateDiagram-v2
    [*] --> pending: session created
    pending --> success: gateway callback (valid signature)
    pending --> failed: callback indicates failure / timeout
    failed --> pending: user retries (new session, new tx_id)
    success --> refunded: admin refund (full)
    success --> partially_refunded: admin refund (partial)
    pending --> [*]: expired after 30min (order cancelled)
    success --> [*]
    refunded --> [*]
    partially_refunded --> [*]
```

---

## Session endpoint

```
POST /api/orders/{id}/payment-session
Authorization: Bearer <token>
Body: { "gateway": "payos", "return_url": "https://..." }

200 OK:
{
  "data": {
    "payment_url": "https://payos.vn/qr/abc123...",
    "gateway": "payos",
    "expires_at": "2026-04-16T10:30:00Z"
  }
}
```

- Caller: authenticated customer who owns the order.
- Order must be in status `pending_payment` (else `409 ORDER_ALREADY_PAID`).
- The active URL + expiry are stored internally on the order before the response is returned. A repeated request while that session is valid returns the same values without calling PayOS again; these fields are never serialized by `OrderResource`.
- `return_url` is also supplied unchanged as PayOS `cancelUrl`; PayOS appends its own return parameters, so an existing `?order_id=...` is preserved.
- The `payments` row is created later, when the gateway calls back (see Webhooks below) — not at session creation.

## Reconcile endpoint

`POST /api/orders/{id}/payment/reconcile` asks PayOS for the authoritative link
state and returns the normal order plus `meta.payment_status` (`success`, `pending`,
or `failed`). Cancelled/expired local orders are still queried: provider `PAID`
is persisted through the same verified-payment handler as the webhook, while the
order stays cancelled and a `PAID_AFTER_CANCELLATION` exception is opened. An unreachable gateway returns
`503 GATEWAY_UNAVAILABLE`; it is never collapsed into a false pending response.

---

## Webhooks

### PayOS — `POST /api/webhooks/payment/payos`

PayOS xác nhận/đăng ký URL bằng một callback probe đã ký (`orderCode=123`, `amount=3000`, `description=VQRIO123`, `reference=TF230204212323`). Backend xác minh HMAC rồi trả `200` cho đúng probe này mà không tạo Order/Payment/Event; callback thật vẫn phải khớp order, amount và các invariant tiền. Lệnh `payments:configure-payos-webhook` gọi API `confirm-webhook`; pipeline deploy chạy lệnh sau khi HTTP được mở lại và chỉ cảnh báo nếu PayOS tạm thời không liên lạc được, vì return/admin/scheduler reconcile vẫn là safety net.

- **Signature:** field `signature` trong body là HMAC-SHA256 của **object `data` bên trong**, sort key rồi nối `key=value&...`; không ký outer envelope.
- Không dùng `x-payos-signature` và code hiện tại **không kiểm freshness/timestamp**. Replay được khống chế ở side effect bằng unique `gateway_transaction_id` + conditional order transition, nhưng request replay vẫn tới application.
- Body example:

```json
{
  "code": "00",
  "desc": "success",
  "data": {
    "orderCode": 12345,
    "paymentLinkId": "plink_abc",
    "amount": 500000,
    "description": "Order #12345",
    "transactionDateTime": "2026-04-16 10:20:00",
    "reference": "FT260824998877"
  },
  "signature": "..."
}
```

### Shared logic

- Public routes (no auth middleware).
- **Signature verification is mandatory.** Thiếu/sai body signature → `400 PAYMENT_SIGNATURE_INVALID`; dùng `hash_equals` để so timing-safe.
- Ba identity không được trộn: `orderCode` là merchant request identity, `paymentLinkId` là payment-link identity, còn `reference` là transaction evidence. `payment_events` chống trùng bằng unique provider-scoped `(gateway, gateway_transaction_reference)`.
- **Idempotency order/tồn kho là lớp riêng:** sau khi tạo payment mới, order vẫn chỉ transition bằng nguyên guard `UPDATE ... WHERE id=? AND status='pending_payment'`. `CommitInventory` chỉ chạy khi affected-row count `> 0`; vì vậy việc xử lý insert conflict không thay thế hay nới lỏng guard chống commit hai lần.
- Callback hợp lệ đã xử lý/duplicate tuần tự trả `200`. Payload hợp lệ chữ ký nhưng tham chiếu order sai hoặc gặp DB lỗi không được bảo đảm luôn 200.

---

## Abandon / timeout

`ReconcileStalePaymentsCommand` (`payments:reconcile-stale`) là safety net khi **cả webhook bị mất lẫn khách không quay lại return page**. Nó gồm cả PayOS order đã bị expiry huỷ nhưng chưa có verified success event/reconciliation, nên tiền đến muộn không thể chỉ tồn tại trong log. `--limit` mặc định 50 và bị clamp trong khoảng 1–200.

Mỗi order gọi thẳng `PaymentService::reconcile()` như endpoint do browser gọi, không copy business logic. PayOS `PAID` đi qua cùng `recordTransaction()`/`firstOrCreate`, conditional transition `pending_payment -> paid` và `CommitInventory`; webhook, browser reconcile và scheduler vì vậy hội tụ vào cùng hai lớp idempotency. `PENDING` không ghi gì. `CANCELLED`/`EXPIRED` được map thành `failed`, xóa payment URL/session-expiry đã cache nhưng **không** cancel order; expiry sweep vẫn quyết định việc nhả reservation sau mốc 30 phút.

Command log outcome từng order. Exception của một order được log + `report()`, không chặn các order sau; cuối batch trả exit code failure nếu có ít nhất một exception. Không có exponential backoff: lần thử lại tự nhiên là tick năm phút kế tiếp. Cap 50 bảo vệ PayOS nhưng backlog lớn hoặc PayOS down liên tục có thể khiến order chưa từng được kiểm tra trước expiry.

Trong `routes/console.php`, reconciliation và expiry đều `everyFiveMinutes()->withoutOverlapping()`, và reconciliation được đăng ký **trước** `release:expired-reservations`; trên một scheduler, nó được gọi trước sweep ở cùng tick. Hai tập tuổi cũng tách nhau: reconcile dùng `> now-30 phút`, expiry dùng `< now-30 phút` (đúng điểm bằng 30 phút chưa thuộc tập nào cho tới tick sau). `withoutOverlapping()` chỉ chống hai lần chạy của **cùng command**, không tạo mutex chung giữa hai command hay hai host. Nếu nhiều scheduler độc lập thực sự chạy đồng thời đúng ranh giới, tiến trình nào thắng state transition trước sẽ quyết định: expiry thắng có thể cancel trước khi reconcile đổi sang paid; reconcile thắng khiến post-lock status re-check của expiry bỏ qua. **Needs human confirmation:** topology/cardinality scheduler production không thể xác nhận từ code; Docker Compose hiện khai báo một scheduler service.

`ReleaseExpiredReservations` job (scheduler, every 5 min):

```sql
SELECT id FROM orders
WHERE status = 'pending_payment'
  AND created_at < NOW() - INTERVAL '30 minutes';
```

For each:

1. Release `reserved_quantity` on each line item's variant.
2. Release voucher usage when the order consumed one.
3. Mark `orders.status = 'cancelled'`.
4. Log `[Order] Released expired reservation` with order/user/item count.

Expiry is derived from `orders.created_at < now()-30 minutes`; there is no independent reservation-expiry column. The action does not update Payment rows.

---

## Refund

### Endpoint

```
POST /api/admin/orders/{id}/refund
Body: { "amount": 500000, "reason": "..." }
```

Permission: `refund`. Policy: order must be `paid`, amount ≤ `total - already_refunded`.

### PayOS refund (manual)

PayOS không hỗ trợ hoàn tiền tự động qua API → admin xử lý hoàn tiền bằng chuyển khoản
ngân hàng ngoài hệ thống, sau đó gọi endpoint refund để ghi nhận. `PaymentService::refund()`
cộng dồn `payments.refunded_amount` + cập nhật trạng thái (xem "State update").

### State update

On successful refund (`PaymentService::refund()`):

- `payments.refunded_amount` accumulates by `amount`.
- If `refunded_amount == payment.amount` (within 0.005 tolerance) → `payments.status = 'refunded'`.
- Else → `payments.status = 'partially_refunded'`.
- Partial refund leaves order status unchanged. A full refund of an order still exactly `paid` restocks surviving variants, releases voucher usage and changes the order to `cancelled`; full refund after another order status does not perform that state change.

Writes an `audit_logs` row with action `payment.refund` (old/new `refunded_amount` + `status`).

---

## Reservation expiry is a separate state transition

`release:expired-reservations` runs every five minutes. It scans `pending_payment` orders whose `created_at` is older than 30 minutes with `chunkById(100)`. Each candidate is reloaded inside a transaction with `SELECT ... FOR UPDATE`; only after acquiring the row lock does the action re-check both `status === pending_payment` and the 30-minute cutoff. The lock winner releases each surviving variant reservation and consumed voucher use, marks the order cancelled, and logs the release. A concurrent runner blocks and then observes `cancelled`, while a payment transition that wins first leaves `paid`; either case skips all release side effects. A later payment callback cannot commit inventory because `PaymentService` only changes an order with status `pending_payment` to paid. The schedule additionally uses `withoutOverlapping()`, which protects one scheduler's overlapping invocations; the database row lock/re-check is the cross-host correctness boundary.

This cleanup is **not** a gateway refund and does not create a Payment row. The repository now has five-minute stale-payment reconciliation rather than a daily `ReconcilePayments` job. It closes the unattended 10–30-minute gap when both the webhook is lost and the customer never returns, subject to PayOS availability and the 50-order per-run cap. Repository code cannot prove production scheduler uptime or PayOS reachability. Sentry is not installed.

---

## Testing

- Unit: signature verifier (PayOS) with crafted payloads.
- Feature: happy path webhook (`PayosWebhookTest`) — paid, commit tồn kho, idempotency.
- Feature: invalid signature → 400.
- Feature: duplicate callback idempotent.
- Feature: reservation release after 30 min (manipulate `created_at`).
- Feature: `ReconcileStalePaymentsCommandTest` — PayOS báo paid trong cửa sổ 10–30 phút, chạy command hai lần không double-commit và sweep sau đó không cancel order paid.
- Feature: `ReleaseExpiredReservationsConcurrencyTest` — gọi release hai lần, reservation của order khác không bị trừ lần hai.
- Feature: `PaymentTransactionInsertRaceTest` — hai recorder cùng transaction ID hội tụ về đúng một Payment; recorder thứ hai no-op và order chỉ paid một lần.

Tests fake the HTTP boundary/registry contract; the current `PaymentGateway` contract returns arrays from `createSession`/`extractTransactionData`, verifies callbacks as boolean and exposes `fetchTransactionStatus`. It has no gateway refund method because refunds are recorded locally and paid manually.

---

## Open questions

Đã close: 1 gateway duy nhất (PayOS — Stripe đã gỡ), adapter interface, webhook idempotency.
Còn open: PayOS refund UX — xem [`decisions-pending.md`](decisions-pending.md).
## Current PayOS and refund truth — 2026-08-24

New PayOS orders use a payment row before callback processing. A signed success persists a verified `payment_events` row exactly once. If local expiry/cancellation won the race, the order stays cancelled, stock/vouchers are not restored, payment truth is retained, and one open `PAID_AFTER_CANCELLATION` exception is created.

Payment-link creation no longer holds order/payment locks during provider I/O. An unknown create outcome is recovered by PayOS lookup using the merchant order code before any new create is attempted.

Refunds are manual in current scope. `requested`/`processing` represent an obligation or work in progress; only `succeeded` with an external reference means transfer evidence was recorded. PayOS payout is not treated as an automated refund API.
