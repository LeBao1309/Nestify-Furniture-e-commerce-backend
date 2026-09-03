<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Exceptions\GatewayUnavailableException;
use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayOsGateway implements PaymentGateway
{
    public function slug(): string
    {
        return 'payos';
    }

    public function createSession(Order $order, string $returnUrl): array
    {
        $payload = [
            'orderCode' => $order->id,
            'amount' => (int) $order->total,
            'description' => "Don hang #{$order->id}",
            'returnUrl' => $returnUrl,
            // payOS appends its own cancel/status query parameters on redirect.
            // Reusing the return URL preserves an existing `?order_id=...` instead
            // of producing a malformed second question mark.
            'cancelUrl' => $returnUrl,
        ];

        // PayOS rejects create-payment-link requests that arrive without a valid
        // HMAC-SHA256 signature over the 5 required fields in alphabetical order.
        // Omitting it caused PayOS to return an error and a null checkoutUrl.
        $payload['signature'] = $this->signCreatePayload($payload);

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'x-client-id' => config('payment.payos.client_id'),
                    'x-api-key' => config('payment.payos.api_key'),
                ])
                ->post('https://api-merchant.payos.vn/v2/payment-requests', $payload);
        } catch (ConnectionException $e) {
            Log::error('[Payment] PayOS createSession transport failure', [
                'order_id' => $order->id,
                'exception' => $e->getMessage(),
            ]);

            throw new GatewayUnavailableException('payos');
        }

        // PayOS reports business failures with HTTP 200 and a non-"00" `code` in the
        // body, so checking the HTTP status alone let rejected requests through and
        // returned payment_url = null. Treat both transport- and body-level failures
        // (and a missing checkoutUrl) as gateway errors.
        $checkoutUrl = $response->json('data.checkoutUrl');

        if ($response->failed() || $response->json('code') !== '00' || empty($checkoutUrl)) {
            Log::error('[Payment] PayOS createSession failed', [
                'order_id' => $order->id,
                'http_status' => $response->status(),
                'code' => $response->json('code'),
                'message' => $response->json('desc'),
            ]);
            throw new GatewayUnavailableException('payos');
        }

        return [
            'payment_url' => $checkoutUrl,
            'order_code' => (int) ($response->json('data.orderCode') ?? $order->id),
            'payment_link_id' => (string) ($response->json('data.paymentLinkId') ?? ''),
        ];
    }

    public function recoverSession(Order $order): ?array
    {
        $data = $this->fetchPaymentRequest($order);
        $checkoutUrl = $data['checkoutUrl'] ?? null;
        if (! is_string($checkoutUrl) || $checkoutUrl === '') {
            return null;
        }

        return [
            'payment_url' => $checkoutUrl,
            'order_code' => (int) ($data['orderCode'] ?? $order->id),
            'payment_link_id' => (string) ($data['id'] ?? $data['paymentLinkId'] ?? ''),
        ];
    }

    /**
     * Build the PayOS create-payment-link signature: HMAC-SHA256, keyed with the
     * checksum key, over `amount`, `cancelUrl`, `description`, `orderCode`,
     * `returnUrl` joined as `key=value&...` in alphabetical key order.
     *
     * @param  array<string, mixed>  $payload
     */
    private function signCreatePayload(array $payload): string
    {
        $fields = [
            'amount' => $payload['amount'],
            'cancelUrl' => $payload['cancelUrl'],
            'description' => $payload['description'],
            'orderCode' => $payload['orderCode'],
            'returnUrl' => $payload['returnUrl'],
        ];

        ksort($fields);
        $signedString = collect($fields)->map(fn ($v, $k) => "{$k}={$v}")->implode('&');

        return hash_hmac('sha256', $signedString, (string) config('payment.payos.checksum_key'));
    }

    public function verifyCallback(Request $request): bool
    {
        // PayOS posts a nested envelope: { code, desc, success, data: {...}, signature }.
        // The signature is an HMAC-SHA256 over the INNER `data` object's fields — sorted
        // alphabetically and joined as `key=value&...`, NOT over the outer wrapper. Signing
        // the top level made every real callback fail verification (400), so paid orders
        // were never marked Paid and stayed pending_payment.
        $signature = (string) $request->input('signature', '');
        $data = $request->input('data');

        if (! is_array($data) || $signature === '') {
            return false;
        }

        ksort($data);
        $payload = collect($data)->map(fn ($v, $k) => "{$k}=".$this->stringifyForSignature($v))->implode('&');
        $expected = hash_hmac('sha256', $payload, (string) config('payment.payos.checksum_key'));

        return hash_equals($expected, $signature);
    }

    public function extractTransactionData(Request $request): array
    {
        // Transaction fields live inside the `data` object (see verifyCallback). The
        // per-transaction result is `data.code` ('00' = success), distinct from the
        // outer envelope `code`.
        $data = (array) $request->input('data', []);

        return [
            'transaction_reference' => (string) ($data['reference'] ?? ''),
            'order_code' => (int) ($data['orderCode'] ?? 0),
            'payment_link_id' => isset($data['paymentLinkId']) ? (string) $data['paymentLinkId'] : null,
            'order_id' => (int) ($data['orderCode'] ?? 0),
            'status' => ($data['code'] ?? null) === '00' ? 'success' : 'failed',
            'amount' => (string) ($data['amount'] ?? ''),
            'occurred_at' => $this->parseTransactionTime($data['transactionDateTime'] ?? null),
        ];
    }

    public function fetchTransactionStatus(Order $order): ?array
    {
        // GET /v2/payment-requests/{orderCode} returns the authoritative link state:
        // data.status ∈ {PENDING, PROCESSING, PAID, CANCELLED, EXPIRED}. Used to
        // reconcile an order whose webhook was delayed or never delivered.
        $data = $this->fetchPaymentRequest($order);
        if ($data === null) {
            return null;
        }
        $payosStatus = $data['status'] ?? null;

        $status = match ($payosStatus) {
            'PAID' => 'success',
            'CANCELLED', 'EXPIRED' => 'failed',
            default => 'pending',
        };

        $transactions = is_array($data['transactions'] ?? null) ? $data['transactions'] : [];
        // The payment-link lookup is authoritative at the link level. Unlike webhook
        // payloads, its transaction entries are not guaranteed to include `code`, and
        // some successful responses omit the transaction list entirely. Prefer the
        // bank reference when present; otherwise use the unique payment-link id as a
        // deterministic idempotency reference instead of rejecting a verified PAID link.
        $paidTransaction = collect($transactions)->first(fn ($transaction) => is_array($transaction)
            && (string) ($transaction['reference'] ?? '') !== '');
        $paymentLinkId = (string) ($data['id'] ?? $data['paymentLinkId'] ?? '');
        $transactionReference = (string) (($paidTransaction['reference'] ?? null) ?: ($data['reference'] ?? ''));
        if ($status === 'success' && $transactionReference === '' && $paymentLinkId !== '') {
            $transactionReference = "payos-link:{$paymentLinkId}";
        }

        return [
            'transaction_reference' => $transactionReference,
            'order_code' => (int) ($data['orderCode'] ?? $order->id),
            'payment_link_id' => $paymentLinkId,
            'order_id' => (int) ($data['orderCode'] ?? $order->id),
            'status' => $status,
            'amount' => (string) ($data['amountPaid'] ?? $data['amount'] ?? $order->total),
        ];
    }

    private function fetchPaymentRequest(Order $order): ?array
    {
        try {
            $response = Http::timeout(10)->withHeaders([
                'x-client-id' => config('payment.payos.client_id'),
                'x-api-key' => config('payment.payos.api_key'),
            ])->get("https://api-merchant.payos.vn/v2/payment-requests/{$order->id}");
        } catch (ConnectionException $e) {
            Log::warning('[Payment] PayOS lookup transport failure', ['order_id' => $order->id, 'exception' => $e->getMessage()]);

            return null;
        }
        if ($response->failed() || $response->json('code') !== '00') {
            Log::warning('[Payment] PayOS lookup failed', ['order_id' => $order->id, 'http_status' => $response->status(), 'code' => $response->json('code')]);

            return null;
        }

        return (array) $response->json('data');
    }

    /**
     * Normalise a `data` field for signing, mirroring PayOS's rules: null/"null"/
     * "undefined" → empty string, booleans → "true"/"false", arrays → sorted JSON.
     */
    private function stringifyForSignature(mixed $value): string
    {
        if ($value === null || $value === 'null' || $value === 'undefined') {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return (string) $value;
    }

    private function parseTransactionTime(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', trim($value), 'Asia/Ho_Chi_Minh')->utc();
        } catch (\Throwable) {
            Log::warning('[Payment] Invalid PayOS transactionDateTime', ['value' => $value]);

            return null;
        }
    }
}
