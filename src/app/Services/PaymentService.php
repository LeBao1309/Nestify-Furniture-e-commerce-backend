<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\CommitInventory;
use App\DTOs\PaymentSessionDTO;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\GatewayUnavailableException;
use App\Exceptions\OrderAlreadyPaidException;
use App\Exceptions\PaymentNotFoundException;
use App\Exceptions\PaymentSignatureInvalidException;
use App\Exceptions\RefundExceedsPaymentException;
use App\Models\AuditLog;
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
        private readonly CommitInventory $commitInventory,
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
                $updated = Order::where('id', $data['order_id'])
                    ->where('status', OrderStatus::PendingPayment->value)
                    ->update(['status' => OrderStatus::Paid->value]);

                // Only commit inventory on the transition we actually performed, so a
                // late/duplicate success callback for an already-paid order can't
                // double-decrement stock.
                if ($updated > 0) {
                    $order = Order::with('items')->find($data['order_id']);

                    foreach ($order->items as $item) {
                        if ($item->variant_id) {
                            $this->commitInventory->execute($item->variant_id, $item->quantity);
                        }
                    }
                }
            }
        });

        Log::info('[Payment] handleCallback', [
            'gateway'        => $gatewaySlug,
            'order_id'       => $data['order_id'],
            'status'         => $data['status'],
            'transaction_id' => $data['transaction_id'],
        ]);
    }

    /**
     * Refund a payment for the given order (admin action).
     *
     * @throws PaymentNotFoundException
     * @throws RefundExceedsPaymentException
     * @throws GatewayUnavailableException
     */
    public function refund(Order $order, float $amount, ?string $reason): Payment
    {
        $payment = Payment::where('order_id', $order->id)
            ->whereIn('status', [PaymentStatus::Success, PaymentStatus::PartiallyRefunded])
            ->latest()
            ->first();

        if (! $payment) {
            throw new PaymentNotFoundException();
        }

        $remaining = (float) $payment->amount - (float) $payment->refunded_amount;

        if ($amount > $remaining) {
            throw new RefundExceedsPaymentException($amount, $remaining);
        }

        $gateway = $this->registry->get($payment->gateway);

        if (! $gateway->refund($payment, $reason ?? '')) {
            throw new GatewayUnavailableException($payment->gateway);
        }

        Log::info('[Payment] refund', [
            'order_id'   => $order->id,
            'payment_id' => $payment->id,
            'amount'     => $amount,
        ]);

        return DB::transaction(function () use ($payment, $amount, $remaining, $reason) {
            $oldRefundedAmount = (float) $payment->refunded_amount;
            $oldStatus         = $payment->status;

            $newRefundedAmount = $oldRefundedAmount + $amount;
            $newStatus         = abs($newRefundedAmount - ((float) $payment->amount)) < 0.005
                ? PaymentStatus::Refunded
                : PaymentStatus::PartiallyRefunded;

            $payment->update([
                'refunded_amount' => $newRefundedAmount,
                'status'          => $newStatus,
            ]);

            AuditLog::create([
                'user_id'     => auth()->id(),
                'action'      => 'payment.refund',
                'entity_type' => 'payment',
                'entity_id'   => $payment->id,
                'old_values'  => ['refunded_amount' => $oldRefundedAmount, 'status' => $oldStatus->value],
                'new_values'  => ['refunded_amount' => $newRefundedAmount, 'status' => $newStatus->value, 'reason' => $reason],
                'ip_address'  => request()->ip(),
            ]);

            return $payment->fresh();
        });
    }
}
