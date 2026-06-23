<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Exceptions\GatewayUnavailableException;
use App\Models\Order;
use Illuminate\Http\Request;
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
            'orderCode'   => $order->id,
            'amount'      => (int) $order->total,
            'description' => "Don hang #{$order->id}",
            'returnUrl'   => $returnUrl,
            'cancelUrl'   => $returnUrl . '?status=cancelled',
        ];

        // PayOS rejects create-payment-link requests that arrive without a valid
        // HMAC-SHA256 signature over the 5 required fields in alphabetical order.
        // Omitting it caused PayOS to return an error and a null checkoutUrl.
        $payload['signature'] = $this->signCreatePayload($payload);

        $response = Http::timeout(10)
            ->withHeaders([
                'x-client-id' => config('payment.payos.client_id'),
                'x-api-key'   => config('payment.payos.api_key'),
            ])
            ->post('https://api-merchant.payos.vn/v2/payment-requests', $payload);

        // PayOS reports business failures with HTTP 200 and a non-"00" `code` in the
        // body, so checking the HTTP status alone let rejected requests through and
        // returned payment_url = null. Treat both transport- and body-level failures
        // (and a missing checkoutUrl) as gateway errors.
        $checkoutUrl = $response->json('data.checkoutUrl');

        if ($response->failed() || $response->json('code') !== '00' || empty($checkoutUrl)) {
            Log::error('[Payment] PayOS createSession failed', [
                'order_id'    => $order->id,
                'http_status' => $response->status(),
                'code'        => $response->json('code'),
                'message'     => $response->json('desc'),
            ]);
            throw new GatewayUnavailableException('payos');
        }

        return [
            'payment_url'    => $checkoutUrl,
            'transaction_id' => (string) $order->id,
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
            'amount'      => $payload['amount'],
            'cancelUrl'   => $payload['cancelUrl'],
            'description' => $payload['description'],
            'orderCode'   => $payload['orderCode'],
            'returnUrl'   => $payload['returnUrl'],
        ];

        ksort($fields);
        $signedString = collect($fields)->map(fn ($v, $k) => "{$k}={$v}")->implode('&');

        return hash_hmac('sha256', $signedString, (string) config('payment.payos.checksum_key'));
    }

    public function verifyCallback(Request $request): bool
    {
        $data      = $request->all();
        $signature = $data['signature'] ?? '';
        unset($data['signature']);

        ksort($data);
        $payload  = collect($data)->map(fn ($v, $k) => "{$k}={$v}")->implode('&');
        $expected = hash_hmac('sha256', $payload, (string) config('payment.payos.checksum_key'));

        return hash_equals($expected, $signature);
    }

    public function extractTransactionData(Request $request): array
    {
        return [
            'transaction_id' => (string) $request->input('orderCode'),
            'order_id'       => (int)    $request->input('orderCode'),
            'status'         => $request->input('code') === '00' ? 'success' : 'failed',
            'amount'         => (string) $request->input('amount'),
        ];
    }

}
