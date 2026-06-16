<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Exceptions\GatewayUnavailableException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;

class StripeGateway implements PaymentGateway
{
    public function slug(): string
    {
        return 'stripe';
    }

    public function createSession(Order $order, string $returnUrl): array
    {
        // Stripe Checkout Session — implementation pending
        throw new GatewayUnavailableException('stripe');
    }

    public function verifyCallback(Request $request): bool
    {
        $payload   = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature', '');
        $secret    = (string) config('payment.stripe.webhook_secret');

        $parts = [];
        foreach (explode(',', $sigHeader) as $part) {
            [$key, $val] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key][] = $val;
        }

        $timestamp  = $parts['t'][0] ?? '';
        $signatures = $parts['v1'] ?? [];

        if ($timestamp === '' || empty($signatures)) {
            return false;
        }

        // Replay protection: reject callbacks whose signed timestamp is outside the
        // tolerance window so a captured-but-valid payload can't be replayed later.
        $tolerance = (int) config('payment.stripe.webhook_tolerance', 300);
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }

    public function extractTransactionData(Request $request): array
    {
        $event    = $request->json()->all();
        $intentId = $event['data']['object']['id'] ?? '';
        $orderId  = (int) ($event['data']['object']['metadata']['order_id'] ?? 0);
        $amount   = (string) (((int) ($event['data']['object']['amount_received'] ?? 0)) / 100);
        $status   = $event['type'] === 'payment_intent.succeeded' ? 'success' : 'failed';

        return [
            'transaction_id' => $intentId,
            'order_id'       => $orderId,
            'status'         => $status,
            'amount'         => $amount,
        ];
    }

    public function refund(Payment $payment, string $reason): bool
    {
        // Stripe refund API — implementation pending
        return false;
    }
}
