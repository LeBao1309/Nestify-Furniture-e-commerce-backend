<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\CommitInventory;
use App\Actions\ReleaseVoucher;
use App\Actions\RestockInventory;
use App\DTOs\PaymentSessionDTO;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Events\PaymentFailed;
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
        private readonly RestockInventory $restockInventory,
        private readonly ReleaseVoucher $releaseVoucher,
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

        // Returns the order to fire a domain event for (paid / failed), or null
        // when no notify-worthy transition happened (e.g. duplicate success).
        $eventOrder = DB::transaction(function () use ($data, $gatewaySlug, $request) {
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

                    return $order;
                }

                return null;
            }

            // Failed callback: notify only while the order is still awaiting payment.
            return Order::where('id', $data['order_id'])
                ->where('status', OrderStatus::PendingPayment->value)
                ->first();
        });

        Log::info('[Payment] handleCallback', [
            'gateway'        => $gatewaySlug,
            'order_id'       => $data['order_id'],
            'status'         => $data['status'],
            'transaction_id' => $data['transaction_id'],
        ]);

        // Dispatch AFTER commit so queued listeners/notifications see persisted state.
        if ($eventOrder) {
            $data['status'] === 'success'
                ? OrderPaid::dispatch($eventOrder)
                : PaymentFailed::dispatch($eventOrder);
        }
    }

    /**
     * Refund a payment for the given order (admin action).
     *
     * @throws PaymentNotFoundException
     * @throws RefundExceedsPaymentException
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

        // Recorded refund: PayOS has no programmatic refund API wired, so admin
        // refunds are RECORDED here (payment status + audit) and the actual money
        // is returned manually via the PayOS dashboard. A FULL refund additionally
        // cancels the order, which restocks inventory + releases the voucher — this
        // is the single restock point (a partial refund touches money only).
        Log::info('[Payment] refund (recorded)', [
            'order_id'   => $order->id,
            'payment_id' => $payment->id,
            'amount'     => $amount,
        ]);

        return DB::transaction(function () use ($order, $payment, $amount, $reason) {
            $oldRefundedAmount = (float) $payment->refunded_amount;
            $oldStatus         = $payment->status;

            $newRefundedAmount = $oldRefundedAmount + $amount;
            $isFullRefund      = abs($newRefundedAmount - ((float) $payment->amount)) < 0.005;
            $newStatus         = $isFullRefund
                ? PaymentStatus::Refunded
                : PaymentStatus::PartiallyRefunded;

            $payment->update([
                'refunded_amount' => $newRefundedAmount,
                'status'          => $newStatus,
            ]);

            // Full refund of a still-paid order ⇒ cancel it once, returning stock + voucher.
            if ($isFullRefund && $order->status === OrderStatus::Paid) {
                $order->loadMissing('items');

                foreach ($order->items as $item) {
                    if ($item->variant_id) {
                        $this->restockInventory->execute($item->variant_id, $item->quantity);
                    }
                }

                if ($order->voucher_id) {
                    $this->releaseVoucher->execute($order->voucher_id, $order->id);
                }

                $order->update(['status' => OrderStatus::Cancelled]);
            }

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
