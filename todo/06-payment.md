# 06 — Payment: PayOS + Stripe + Webhooks

> **Phụ thuộc:** `01-foundation`, `05-order`
> **Complexity:** L — dual gateway, webhook verification, idempotency
> **Reference:** `docs/12-payment.md` cho sequence diagrams và adapter pattern

---

## Artisan setup commands

```bash
php artisan make:resource PaymentResource
touch app/Contracts/PaymentGateway.php
touch app/Services/Payment/PaymentGatewayRegistry.php
touch app/Services/Payment/PayOsGateway.php
touch app/Services/Payment/StripeGateway.php
touch app/Services/PaymentService.php
touch app/Http/Controllers/PaymentSessionController.php
touch app/Http/Controllers/WebhookController.php
touch app/Exceptions/PaymentSignatureInvalidException.php
```

---

## Response contract

```json
// POST /api/orders/{id}/payment-session → 200
{
  "data": {
    "payment_url": "https://pay.payos.vn/web/...",
    "gateway": "payos",
    "expires_at": "2026-04-22T00:30:00+00:00"
  }
}

// POST /api/webhooks/payment/payos → 200 (gateway expects 200)
{ "data": { "received": true } }

// Error: signature invalid → 400
{ "error": { "code": "PAYMENT_SIGNATURE_INVALID", "message": "Webhook signature không hợp lệ." } }
```

---

## Layer checklist

### Contract: PaymentGateway interface

**Artisan:** `touch app/Contracts/PaymentGateway.php`

**Tại sao:** Cả PayOS lẫn Stripe implement cùng interface — Controller và Service không biết gateway nào đang được dùng. Sau này thêm gateway mới chỉ cần implement interface, không sửa code hiện tại.

**Cách làm:**
```php
// app/Contracts/PaymentGateway.php
interface PaymentGateway
{
    public function slug(): string;  // 'payos' | 'stripe'

    public function createSession(Order $order, string $returnUrl): array;
    // returns: ['payment_url' => '...', 'transaction_id' => '...']

    public function verifyCallback(Request $request): bool;

    public function extractTransactionData(Request $request): array;
    // returns: ['transaction_id' => '...', 'status' => 'success|failed', 'amount' => '...']

    public function refund(Payment $payment, string $reason): bool;
}
```

**Kết quả hoàn thành:**
- [ ] Interface có đủ 4 methods
- [ ] PayOsGateway và StripeGateway implement đầy đủ

**Optimize:** `PaymentGatewayRegistry` inject tất cả gateways, resolve bằng `slug()` — không switch/case.

---

### Gateway: PayOsGateway

**Artisan:** Tạo thủ công: `touch app/Services/Payment/PayOsGateway.php`

**Tại sao:** Implement PayOS-specific signature verification và API call.

**Cách làm:**
```php
class PayOsGateway implements PaymentGateway
{
    public function slug(): string { return 'payos'; }

    public function verifyCallback(Request $request): bool
    {
        $data      = $request->all();
        $signature = $data['signature'] ?? '';
        unset($data['signature']);

        // Sort keys alphabetically, concat as key=value&...
        ksort($data);
        $payload      = collect($data)->map(fn($v, $k) => "$k=$v")->implode('&');
        $expectedSig  = hash_hmac('sha256', $payload, config('services.payos.checksum_key'));

        return hash_equals($expectedSig, $signature);
    }

    public function createSession(Order $order, string $returnUrl): array
    {
        // Call PayOS API — xem docs/12-payment.md cho API spec
        $response = Http::withHeaders(['x-client-id' => config('services.payos.client_id')])
            ->post('https://api-merchant.payos.vn/v2/payment-requests', [
                'orderCode'   => $order->id,
                'amount'      => (int) $order->total,
                'description' => "Thanh toan don hang #{$order->id}",
                'returnUrl'   => $returnUrl,
                'cancelUrl'   => $returnUrl . '?status=cancelled',
            ]);
        return [
            'payment_url'    => $response['data']['checkoutUrl'],
            'transaction_id' => (string) $order->id,
        ];
    }

    public function extractTransactionData(Request $request): array
    {
        return [
            'transaction_id' => (string) $request->input('orderCode'),
            'order_id'       => (int) $request->input('orderCode'),
            'status'         => $request->input('code') === '00' ? 'success' : 'failed',
            'amount'         => (string) $request->input('amount'),
        ];
    }

    public function refund(Payment $payment, string $reason): bool
    {
        // PayOS refund API — implement per docs/12-payment.md
        return true;
    }
}
```

**Kết quả hoàn thành:**
- [ ] `verifyCallback()` dùng `hash_equals()` — timing-safe comparison
- [ ] Signature verify TRƯỚC khi xử lý bất kỳ data nào

**Optimize:** `hash_equals()` cho signature comparison — timing-safe, tránh timing attack.

---

### WebhookController

**Artisan:** `php artisan make:controller WebhookController`

**Tại sao:** Webhook endpoint không có auth middleware — gateway gọi trực tiếp, không có Bearer token. Security qua signature verify.

**Cách làm:**
```php
class WebhookController extends Controller
{
    public function payos(Request $request, PaymentService $service): JsonResponse
    {
        try {
            $service->handleCallback('payos', $request);
            return response()->json(['data' => ['received' => true]]);
        } catch (PaymentSignatureInvalidException) {
            return response()->json([
                'error' => ['code' => 'PAYMENT_SIGNATURE_INVALID', 'message' => 'Webhook signature không hợp lệ.'],
            ], 400);
        }
    }

    public function stripe(Request $request, PaymentService $service): JsonResponse
    {
        try {
            $service->handleCallback('stripe', $request);
            return response()->json(['data' => ['received' => true]]);
        } catch (PaymentSignatureInvalidException) {
            return response()->json([
                'error' => ['code' => 'PAYMENT_SIGNATURE_INVALID', 'message' => 'Webhook signature không hợp lệ.'],
            ], 400);
        }
    }
}
```

**Kết quả hoàn thành:**
- [ ] Webhook route KHÔNG có `auth:sanctum` middleware
- [ ] Luôn return 200 sau khi xử lý thành công — gateway retry nếu nhận non-2xx

**Optimize:** Return 200 ngay cả khi lỗi business logic (chỉ 400 khi signature sai) — gateway không retry nếu nhận 200.

---

### Service: PaymentService (handleCallback)

**Artisan:** Tạo thủ công: `touch app/Services/PaymentService.php`

**Tại sao:** Idempotency + atomic order status update trong 1 transaction.

**Cách làm:**
```php
public function handleCallback(string $gatewaySlug, Request $request): void
{
    $gateway = $this->registry->get($gatewaySlug);

    if (!$gateway->verifyCallback($request)) {
        throw new PaymentSignatureInvalidException();
    }

    $data = $gateway->extractTransactionData($request);

    // Idempotency — đã xử lý rồi thì skip
    if (Payment::where('gateway_transaction_id', $data['transaction_id'])->exists()) {
        return;
    }

    DB::transaction(function () use ($data, $gatewaySlug) {
        $payment = Payment::create([
            'order_id'               => $data['order_id'],
            'gateway'                => $gatewaySlug,
            'gateway_transaction_id' => $data['transaction_id'],
            'status'                 => $data['status'],
            'amount'                 => $data['amount'],
        ]);

        if ($data['status'] === 'success') {
            Order::where('id', $data['order_id'])
                ->where('status', 'pending_payment')
                ->update(['status' => 'paid']);
        }
    });
}
```

**Kết quả hoàn thành:**
- [ ] Verify signature TRƯỚC khi insert
- [ ] Idempotency check bằng `gateway_transaction_id` UNIQUE
- [ ] Order status update atomic với Payment insert

**Optimize:** Check `gateway_transaction_id` EXISTS trước khi bắt đầu transaction — tránh mở transaction cho duplicate callbacks.

---

## Acceptance criteria

- [ ] `POST /api/webhooks/payment/payos` signature sai → 400
- [ ] `POST /api/webhooks/payment/payos` signature đúng, success → order status = `paid`
- [ ] Retry webhook cùng `transaction_id` → idempotent (không tạo duplicate)
- [ ] Feature tests mock HTTP call đến gateway
