# 12 — Payment

> **Status:** Reference.
> **Last updated:** 2026-06-18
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

    /**
     * Initiate a refund. Returns true on success, false if unsupported/failed.
     */
    public function refund(Payment $payment, string $reason): bool;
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
or `failed`). `CANCELLED`/`EXPIRED` maps to `failed` without recording a failed
transaction or changing the order state. An unreachable gateway returns
`503 GATEWAY_UNAVAILABLE`; it is never collapsed into a false pending response.

---

## Webhooks

### PayOS — `POST /api/webhooks/payment/payos`

- **Signature:** `HMAC-SHA256(json_stringify(sort_keys(payload)), PAYOS_CHECKSUM_KEY)`.
- **Header:** `x-payos-signature`.
- **Timestamp check:** reject if payload timestamp older than 5 min.
- Body example:

```json
{
  "code": "00",
  "desc": "success",
  "data": {
    "orderCode": 12345,
    "amount": 500000,
    "description": "Order #12345",
    "transactionDateTime": "2026-04-16 10:20:00",
    "reference": "payos_tx_789"
  },
  "signature": "..."
}
```

### Shared logic

- Public routes (no auth middleware).
- **Signature verification is mandatory.** Failure → `400 PAYMENT_SIGNATURE_INVALID` + log `payment.webhook.rejected`.
- **Idempotent:** `payments.gateway_transaction_id` UNIQUE. Duplicate callback → `ON CONFLICT DO NOTHING`, return 200 (gateway retries will stop).
- Always return `200` on valid signature (even if already processed) — otherwise gateway retries indefinitely.

---

## Abandon / timeout

`ReleaseExpiredReservations` job (scheduler, every 5 min):

```sql
SELECT id FROM orders
WHERE status = 'pending_payment'
  AND created_at < NOW() - INTERVAL '30 minutes';
```

For each:

1. Release `reserved_quantity` on each line item's variant.
2. Mark `orders.status = 'cancelled'`.
3. Log `order.expired` with order_id.
4. Any lingering `pending` payment rows → `status='failed'`.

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
- `orders.status` is unchanged by a refund.

Writes an `audit_logs` row with action `payment.refund` (old/new `refunded_amount` + `status`).

---

## Reconciliation (daily)

Job `ReconcilePayments` (scheduled 03:00 daily):

1. Fetch gateway transactions for prior day (PayOS).
2. For each gateway tx: find matching `payments` row.
3. Mismatch (amount, status) → log `payment.reconciliation.mismatch` at `critical` level + Sentry alert.
4. No-op if all match.

PayOS: use their admin API or CSV export (check current PayOS capabilities when implementing).

---

## Testing

- Unit: signature verifier (PayOS) with crafted payloads.
- Feature: happy path webhook (`PayosWebhookTest`) — paid, commit tồn kho, idempotency.
- Feature: invalid signature → 400.
- Feature: duplicate callback idempotent.
- Feature: reservation release after 30 min (manipulate `created_at`).

Fakes:

```php
// tests/Fakes/PayosFakeGateway.php
class PayosFakeGateway implements PaymentGateway
{
    public function slug(): string { return 'payos'; }

    public function createSession(Order $order): PaymentSession
    {
        return new PaymentSession(
            redirectUrl: 'https://payos.fake/qr/' . $order->id,
            txId: 'payos_fake_' . $order->id,
            expiresAt: now()->addMinutes(30),
        );
    }

    public function verifyCallback(Request $request): PaymentResult
    {
        return new PaymentResult(
            success: (bool) $request->input('success', true),
            txId: $request->input('tx_id'),
            amount: Money::vnd($request->input('amount')),
        );
    }

    public function refund(Payment $payment, Money $amount): RefundResult
    {
        return RefundResult::pendingManual();
    }
}
```

---

## Open questions

Đã close: 1 gateway duy nhất (PayOS — Stripe đã gỡ), adapter interface, webhook idempotency.
Còn open: PayOS refund UX — xem [`decisions-pending.md`](decisions-pending.md).
