<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Exceptions\GatewayUnavailableException;
use App\Models\Order;
use App\Models\Payment;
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
        $response = Http::timeout(10)
            ->withHeaders([
                'x-client-id' => config('payment.payos.client_id'),
                'x-api-key'   => config('payment.payos.api_key'),
            ])
            ->post('https://api-merchant.payos.vn/v2/payment-requests', [
                'orderCode'   => $order->id,
                'amount'      => (int) $order->total,
                'description' => "Don hang #{$order->id}",
                'returnUrl'   => $returnUrl,
                'cancelUrl'   => $returnUrl . '?status=cancelled',
            ]);

        if ($response->failed()) {
            Log::error('[Payment] PayOS createSession failed', [
                'order_id'    => $order->id,
                'http_status' => $response->status(),
                'message'     => $response->json('desc'),
            ]);
            throw new GatewayUnavailableException('payos');
        }

        return [
            'payment_url'    => $response->json('data.checkoutUrl'),
            'transaction_id' => (string) $order->id,
        ];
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

    public function refund(Payment $payment, string $reason): bool
    {
        // PayOS refund API — implementation pending
        return false;
    }
}
