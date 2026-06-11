<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\PaymentSessionDTO;
use App\Enums\OrderStatus;
use App\Exceptions\OrderAlreadyPaidException;
use App\Exceptions\PaymentSignatureInvalidException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentGatewayRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayRegistry $registry,
    ) {}

    public function createSession(Order $order, PaymentSessionDTO $dto): array
    {
        if ($order->status !== OrderStatus::PendingPayment) {
            throw new OrderAlreadyPaidException();
        }

        Log::info('[Payment] createSession', [
            'user_id'  => $order->user_id,
            'order_id' => $order->id,
            'gateway'  => $dto->gateway,
        ]);

        $gateway = $this->registry->get($dto->gateway);
        $session = $gateway->createSession($order, $dto->returnUrl);

        return [
            'payment_url' => $session['payment_url'],
            'gateway'     => $dto->gateway,
            'expires_at'  => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function handleCallback(string $gatewaySlug, Request $request): void
    {
        $gateway = $this->registry->get($gatewaySlug);

        if (! $gateway->verifyCallback($request)) {
            throw new PaymentSignatureInvalidException();
        }

        $data = $gateway->extractTransactionData($request);

        // Idempotency: skip if this transaction was already processed
        if (Payment::where('gateway_transaction_id', $data['transaction_id'])->exists()) {
            Log::info('[Payment] duplicate callback ignored', [
                'gateway'        => $gatewaySlug,
                'transaction_id' => $data['transaction_id'],
            ]);
            return;
        }

        DB::transaction(function () use ($data, $gatewaySlug, $request) {
            Payment::create([
                'order_id'               => $data['order_id'],
                'gateway'                => $gatewaySlug,
                'gateway_transaction_id' => $data['transaction_id'],
                'status'                 => $data['status'],
                'amount'                 => $data['amount'],
                'raw_response'           => $request->all(),
            ]);

            if ($data['status'] === 'success') {
                Order::where('id', $data['order_id'])
                    ->where('status', OrderStatus::PendingPayment->value)
                    ->update(['status' => OrderStatus::Paid->value]);
            }
        });

        Log::info('[Payment] handleCallback', [
            'gateway'        => $gatewaySlug,
            'order_id'       => $data['order_id'],
            'status'         => $data['status'],
            'transaction_id' => $data['transaction_id'],
        ]);
    }
}
