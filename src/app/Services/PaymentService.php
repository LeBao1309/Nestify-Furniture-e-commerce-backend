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
        private readonly RestockInventory $restockInventory,
        private readonly ReleaseVoucher $releaseVoucher,
    ) {}

    public function createSession(Order $order, PaymentSessionDTO $dto): array
    {
        return DB::transaction(function () use ($order, $dto) {
            // A response can be lost after PayOS creates the link. Lock and persist
            // the active URL before responding so a retry returns it instead of
            // attempting to create a second link for the same orderCode.
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $payment && in_array($lockedOrder->status, [OrderStatus::PendingPayment, OrderStatus::PendingConfirmation], true)) {
                $payment = Payment::create([
                    'order_id' => $lockedOrder->id,
                    'gateway' => $dto->gateway,
                    'gateway_transaction_id' => null,
                    'status' => PaymentStatus::Pending,
                    'amount' => $lockedOrder->total,
                    'paid_amount' => 0,
                ]);
            }

            if (! in_array($lockedOrder->status, [OrderStatus::PendingPayment, OrderStatus::PendingConfirmation], true)
                || $payment?->gateway !== $dto->gateway
                || $payment->status === PaymentStatus::Paid) {
                throw new OrderAlreadyPaidException;
            }

            if (
                $lockedOrder->payment_url
                && $lockedOrder->payment_session_expires_at?->isFuture()
            ) {
                return [
                    'payment_url' => $lockedOrder->payment_url,
                    'gateway' => $dto->gateway,
                    'expires_at' => $lockedOrder->payment_session_expires_at->toIso8601String(),
                ];
            }

            Log::info('[Payment] createSession', [
                'user_id' => $lockedOrder->user_id,
                'order_id' => $lockedOrder->id,
                'gateway' => $dto->gateway,
            ]);

            $gateway = $this->registry->get($dto->gateway);
            $returnUrl = $this->returnUrlFor($lockedOrder);
            $session = $gateway->createSession($lockedOrder, $returnUrl);
            $expiresAt = now()->addMinutes(30);

            if ($payment?->status === PaymentStatus::Failed) {
                $payment->update([
                    'status' => PaymentStatus::Pending,
                    'terminal_reason' => null,
                    'gateway_transaction_id' => null,
                    'raw_response' => null,
                ]);
            }

            $lockedOrder->update([
                'payment_url' => $session['payment_url'],
                'payment_session_expires_at' => $expiresAt,
            ]);

            return [
                'payment_url' => $session['payment_url'],
                'gateway' => $dto->gateway,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        });
    }

    private function returnUrlFor(Order $order): string
    {
        $baseUrl = (string) config('payment.payos.return_url');
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl.$separator.http_build_query(['order_id' => $order->id]);
    }

    public function handleCallback(string $gatewaySlug, Request $request): void
    {
        $gateway = $this->registry->get($gatewaySlug);

        if (! $gateway->verifyCallback($request)) {
            throw new PaymentSignatureInvalidException;
        }

        $data = $gateway->extractTransactionData($request);

        $eventOrder = $this->recordTransaction($gatewaySlug, $data, $request->all());

        Log::info('[Payment] handleCallback', [
            'gateway' => $gatewaySlug,
            'order_id' => $data['order_id'],
            'status' => $data['status'],
            'transaction_id' => $data['transaction_id'],
        ]);

        $this->dispatchPaymentEvent($eventOrder, $data['status']);
    }

    /**
     * Synchronous fallback for the async webhook: confirm an order's payment by asking
     * the gateway directly (PayOS get-payment-link-info) and apply the Paid transition
     * if — and only if — the gateway reports success. This is what stops a delayed or
     * undelivered webhook from leaving a genuinely-paid order stuck in pending_payment.
     *
     * Safe to call repeatedly: it no-ops once the order is settled, reports pending and
     * failed gateway states distinctly, and only records a transaction on success so a
     * failed link does not poison a later retry.
     *
     * @return array{order: Order, payment_status: 'success'|'pending'|'failed'}
     */
    public function reconcile(Order $order, string $gatewaySlug = 'payos'): array
    {
        $payment = $order->latestPayment()->first();
        if ($payment?->status === PaymentStatus::Paid) {
            return [
                'order' => $order,
                'payment_status' => 'success',
            ];
        }
        if ($order->status === OrderStatus::Cancelled) {
            return ['order' => $order, 'payment_status' => 'failed'];
        }

        $gateway = $this->registry->get($gatewaySlug);
        $data = $gateway->fetchTransactionStatus($order);

        if ($data === null) {
            throw new GatewayUnavailableException($gatewaySlug);
        }

        if ($data['status'] === 'pending') {
            return ['order' => $order, 'payment_status' => 'pending'];
        }

        if ($data['status'] === 'failed') {
            // Do not hand a cancelled/expired cached link back from a later retry.
            $order->update([
                'payment_url' => null,
                'payment_session_expires_at' => null,
            ]);

            return [
                'order' => $order->fresh(['items', 'shippingAddress']),
                'payment_status' => 'failed',
            ];
        }

        $eventOrder = $this->recordTransaction($gatewaySlug, $data, ['source' => 'reconcile'] + $data);

        Log::info('[Payment] reconcile', [
            'gateway' => $gatewaySlug,
            'order_id' => $order->id,
            'transaction_id' => $data['transaction_id'],
        ]);

        $this->dispatchPaymentEvent($eventOrder, $data['status']);

        $freshOrder = $order->fresh();
        $freshOrder->update([
            'payment_url' => null,
            'payment_session_expires_at' => null,
        ]);

        return [
            'order' => $freshOrder->fresh(['items', 'shippingAddress']),
            'payment_status' => 'success',
        ];
    }

    /**
     * Persist a gateway transaction and apply its order-state transition, idempotently
     * (keyed on gateway_transaction_id). Shared by the webhook and the reconcile path.
     * Returns the order to fire a domain event for, or null when nothing notify-worthy
     * changed (duplicate transaction, or an order no longer awaiting payment).
     *
     * @param  array{transaction_id: string, order_id: int, status: string, amount: string}  $data
     * @param  array<string, mixed>  $rawResponse
     */
    private function recordTransaction(string $gatewaySlug, array $data, array $rawResponse): ?Order
    {
        return DB::transaction(function () use ($data, $gatewaySlug, $rawResponse) {
            // Every money transition takes locks in the same order. This is the
            // cross-source boundary shared by webhook and reconcile.
            $order = Order::query()->whereKey($data['order_id'])->lockForUpdate()->firstOrFail();
            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (bccomp((string) $data['amount'], (string) $order->total, 2) !== 0) {
                Log::warning('[Payment] amount mismatch rejected', [
                    'gateway' => $gatewaySlug,
                    'order_id' => $order->id,
                    'transaction_id' => $data['transaction_id'],
                ]);
                throw new PaymentSignatureInvalidException;
            }

            $duplicate = Payment::query()
                ->where('gateway_transaction_id', $data['transaction_id'])
                ->when($payment, fn ($query) => $query->where('id', '!=', $payment->id))
                ->exists();

            if ($duplicate || ($payment?->gateway_transaction_id === $data['transaction_id']
                && $payment->status === PaymentStatus::Paid)) {
                Log::info('[Payment] duplicate transaction ignored', [
                    'gateway' => $gatewaySlug,
                    'transaction_id' => $data['transaction_id'],
                ]);

                return null;
            }

            if (! $payment) {
                // Compatibility for legacy orders created before checkout began
                // creating a pending payment row.
                $payment = Payment::create([
                    'order_id' => $order->id,
                    'gateway' => $gatewaySlug,
                    'gateway_transaction_id' => null,
                    'status' => PaymentStatus::Pending,
                    'amount' => $order->total,
                    'paid_amount' => 0,
                ]);
            }

            if ($payment->gateway !== $gatewaySlug || $payment->status === PaymentStatus::Waived) {
                throw new PaymentSignatureInvalidException;
            }

            if ($data['status'] === 'success') {
                if ($order->status === OrderStatus::Cancelled
                    && $payment->status === PaymentStatus::Failed
                    && $payment->terminal_reason === 'reservation_expired') {
                    Log::critical('[Payment] late paid callback lost expiry race; manual reconciliation required', [
                        'gateway' => $gatewaySlug,
                        'order_id' => $order->id,
                        'transaction_id' => $data['transaction_id'],
                    ]);

                    return null;
                }

                if ($payment->status === PaymentStatus::Paid) {
                    return null;
                }

                $payment->update([
                    'gateway_transaction_id' => $data['transaction_id'],
                    'status' => PaymentStatus::Paid,
                    'terminal_reason' => null,
                    'paid_amount' => $payment->amount,
                    'paid_at' => now(),
                    'raw_response' => $rawResponse,
                ]);

                $updated = $order->status === OrderStatus::PendingPayment;
                if ($updated) { // legacy orders only; new orders retain fulfillment state.
                    $order->update(['status' => OrderStatus::Paid]);
                }

                // Only commit inventory on the transition we actually performed, so a
                // late/duplicate success callback for an already-paid order can't
                // double-decrement stock.
                if ($updated || $order->status === OrderStatus::PendingConfirmation) {
                    $order->load('items');

                    foreach ($order->items as $item) {
                        if ($item->variant_id) {
                            $this->commitInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:sale:{$item->variant_id}", $order->id, 'payment_paid');
                        }
                    }

                    return $order;
                }

                return null;
            }

            if ($payment->status !== PaymentStatus::Paid) {
                $payment->update([
                    'gateway_transaction_id' => $data['transaction_id'],
                    'status' => PaymentStatus::Failed,
                    'terminal_reason' => 'gateway_failed',
                    'raw_response' => $rawResponse,
                ]);
            }

            // Failed transaction: notify only while the order is still awaiting payment.
            return in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::PendingConfirmation], true) ? $order : null;
        });
    }

    /**
     * Dispatch the domain event for a settled transaction AFTER the DB commit, so queued
     * listeners/notifications observe persisted state. No-op when nothing changed.
     */
    private function dispatchPaymentEvent(?Order $order, string $status): void
    {
        if (! $order) {
            return;
        }

        $status === 'success'
            ? OrderPaid::dispatch($order)
            : PaymentFailed::dispatch($order);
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
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded])
            ->latest()
            ->first();

        if (! $payment) {
            throw new PaymentNotFoundException;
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
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'amount' => $amount,
        ]);

        return DB::transaction(function () use ($order, $payment, $amount, $reason) {
            $oldRefundedAmount = (float) $payment->refunded_amount;
            $oldStatus = $payment->status;

            $newRefundedAmount = $oldRefundedAmount + $amount;
            $isFullRefund = abs($newRefundedAmount - ((float) $payment->amount)) < 0.005;
            $newStatus = $isFullRefund
                ? PaymentStatus::Refunded
                : PaymentStatus::PartiallyRefunded;

            $payment->update([
                'refunded_amount' => $newRefundedAmount,
                'status' => $newStatus,
                'refunded_at' => now(),
            ]);

            // Full refund of a still-paid order ⇒ cancel it once, returning stock + voucher.
            if ($isFullRefund && $order->status === OrderStatus::Paid) {
                $order->loadMissing('items');

                foreach ($order->items as $item) {
                    if ($item->variant_id) {
                        $this->restockInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:restock:{$item->variant_id}", $order->id, 'full_refund');
                    }
                }

                if ($order->voucher_id) {
                    $this->releaseVoucher->execute($order->voucher_id, $order->id);
                }

                $order->update(['status' => OrderStatus::Cancelled]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'payment.refund',
                'entity_type' => 'payment',
                'entity_id' => $payment->id,
                'old_values' => ['refunded_amount' => $oldRefundedAmount, 'status' => $oldStatus->value],
                'new_values' => ['refunded_amount' => $newRefundedAmount, 'status' => $newStatus->value, 'reason' => $reason],
                'ip_address' => request()->ip(),
            ]);

            return $payment->fresh();
        });
    }

    public function completeManualRefund(Order $order, string $reference, ?string $note): Payment
    {
        return DB::transaction(function () use ($order, $reference, $note) {
            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->where('gateway', 'payos')
                ->where('status', PaymentStatus::Refunded)
                ->lockForUpdate()
                ->latest()
                ->first();

            if (! $payment) {
                throw new PaymentNotFoundException;
            }

            if ($payment->manual_refund_completed_at) {
                return $payment;
            }

            $payment->update([
                'manual_refund_completed_at' => now(),
                'manual_refund_completed_by' => auth()->id(),
                'manual_refund_reference' => $reference,
                'manual_refund_note' => $note,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'payment.manual_refund_completed',
                'entity_type' => 'payment',
                'entity_id' => $payment->id,
                'old_values' => ['manual_refund_completed_at' => null],
                'new_values' => [
                    'manual_refund_completed_at' => $payment->manual_refund_completed_at?->toIso8601String(),
                    'reference' => $reference,
                    'note' => $note,
                ],
                'ip_address' => request()->ip(),
            ]);

            return $payment->fresh();
        });
    }

    /**
     * Record a full refund when a customer cancels a still-refundable order. This is
     * MONEY-ONLY: it marks the successful payment as refunded + audits it, but does
     * NOT restock/release voucher/cancel the order — {@see OrderService::cancel} owns
     * those (calling both would double-restock). Returns the payment, or null when the
     * order had no captured online payment (e.g. COD → nothing to refund).
     *
     * The actual payout is still manual (admin returns money via the PayOS dashboard);
     * this only records the obligation so it isn't lost.
     */
    public function recordCancellationRefund(Order $order, ?string $reason = null): ?Payment
    {
        $payment = Payment::where('order_id', $order->id)
            ->lockForUpdate()
            ->latest()
            ->first();

        if (! $payment) {
            return null;
        }

        if ($payment->gateway === 'cod' && $payment->status === PaymentStatus::Pending) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'terminal_reason' => 'order_cancelled',
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'payment.cancelled',
                'entity_type' => 'payment',
                'entity_id' => $payment->id,
                'old_values' => ['status' => PaymentStatus::Pending->value],
                'new_values' => [
                    'status' => PaymentStatus::Failed->value,
                    'terminal_reason' => 'order_cancelled',
                ],
                'ip_address' => request()->ip(),
            ]);

            return null;
        }

        if ($payment->status === PaymentStatus::Refunded) {
            return $payment; // idempotent — already recorded.
        }

        if ($payment->gateway !== 'payos'
            || ! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)) {
            return null;
        }

        $oldRefundedAmount = (float) $payment->refunded_amount;
        $oldStatus = $payment->status;

        $payment->update([
            'refunded_amount' => (float) $payment->amount,
            'status' => PaymentStatus::Refunded,
            'refunded_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'payment.refund',
            'entity_type' => 'payment',
            'entity_id' => $payment->id,
            'old_values' => ['refunded_amount' => $oldRefundedAmount, 'status' => $oldStatus->value],
            'new_values' => [
                'refunded_amount' => (float) $payment->amount,
                'status' => PaymentStatus::Refunded->value,
                'reason' => $reason ?? 'customer_cancellation',
                'source' => 'customer_cancellation',
            ],
            'ip_address' => request()->ip(),
        ]);

        return $payment->fresh();
    }
}
