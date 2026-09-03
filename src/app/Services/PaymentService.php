<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\CommitInventory;
use App\DTOs\PaymentSessionDTO;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Events\PaymentFailed;
use App\Exceptions\GatewayUnavailableException;
use App\Exceptions\OrderAlreadyPaidException;
use App\Exceptions\PaymentSignatureInvalidException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentException;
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
        $prepared = DB::transaction(function () use ($order, $dto) {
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
                return ['cached' => [
                    'payment_url' => $lockedOrder->payment_url,
                    'gateway' => $dto->gateway,
                    'expires_at' => $lockedOrder->payment_session_expires_at->toIso8601String(),
                ]];
            }

            return ['order' => $lockedOrder->fresh(), 'payment_id' => $payment->id];
        }, 3);

        if (isset($prepared['cached'])) {
            return $prepared['cached'];
        }

        $preparedOrder = $prepared['order'];
        $gateway = $this->registry->get($dto->gateway);
        Log::info('[Payment] createSession', ['user_id' => $preparedOrder->user_id, 'order_id' => $preparedOrder->id, 'gateway' => $dto->gateway]);

        // Decision Log:
        // Do not hold Order/Payment locks across PayOS I/O. If create has an unknown
        // outcome, lookup by the stable orderCode before any retry can create again.
        try {
            $session = $gateway->createSession($preparedOrder, $this->returnUrlFor($preparedOrder));
        } catch (GatewayUnavailableException $e) {
            $session = $gateway->recoverSession($preparedOrder);
            if ($session === null) {
                throw $e;
            }
        }

        return DB::transaction(function () use ($preparedOrder, $prepared, $dto, $session) {
            $lockedOrder = Order::query()->whereKey($preparedOrder->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($prepared['payment_id'])->lockForUpdate()->firstOrFail();
            if (! in_array($lockedOrder->status, [OrderStatus::PendingPayment, OrderStatus::PendingConfirmation], true)
                || $payment->status === PaymentStatus::Paid) {
                throw new OrderAlreadyPaidException;
            }
            if ($lockedOrder->payment_url && $lockedOrder->payment_session_expires_at?->isFuture()) {
                return ['payment_url' => $lockedOrder->payment_url, 'gateway' => $dto->gateway, 'expires_at' => $lockedOrder->payment_session_expires_at->toIso8601String()];
            }
            if ($payment->status === PaymentStatus::Failed) {
                $payment->update(['status' => PaymentStatus::Pending, 'terminal_reason' => null, 'gateway_transaction_id' => null, 'raw_response' => null]);
            }
            $payment->update([
                'gateway_order_code' => $session['order_code'] ?? $lockedOrder->id,
                'gateway_payment_link_id' => ($session['payment_link_id'] ?? '') ?: null,
            ]);
            $expiresAt = now()->addMinutes(30);
            $lockedOrder->update(['payment_url' => $session['payment_url'], 'payment_session_expires_at' => $expiresAt]);

            return ['payment_url' => $session['payment_url'], 'gateway' => $dto->gateway, 'expires_at' => $expiresAt->toIso8601String()];
        }, 3);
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

        // PayOS validates a webhook URL by posting its documented, correctly signed
        // probe transaction. It does not belong to a merchant order and must receive
        // 2xx without creating payment data; otherwise PayOS refuses to register the
        // webhook and real payments are left to reconciliation fallbacks.
        if ($gatewaySlug === 'payos'
            && $data['order_code'] === 123
            && bccomp((string) $data['amount'], '3000', 2) === 0
            && $data['transaction_reference'] === 'TF230204212323'
            && $request->input('data.description') === 'VQRIO123') {
            Log::info('[Payment] PayOS webhook registration probe acknowledged');

            return;
        }

        $eventOrder = $this->recordTransaction($gatewaySlug, $data, $request->all());

        Log::info('[Payment] handleCallback', [
            'gateway' => $gatewaySlug,
            'order_id' => $data['order_id'],
            'status' => $data['status'],
            'transaction_reference' => $data['transaction_reference'],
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
        $gateway = $this->registry->get($gatewaySlug);
        $data = $gateway->fetchTransactionStatus($order);

        if ($data === null) {
            throw new GatewayUnavailableException($gatewaySlug);
        }

        if ($data['status'] === 'pending') {
            return ['order' => $order, 'payment_status' => 'pending'];
        }

        if ($data['status'] === 'failed') {
            $order = $this->recordFailedReconciliation($order->id, $data);

            return [
                'order' => $order->load(['items', 'shippingAddress']),
                'payment_status' => 'failed',
            ];
        }

        $eventOrder = $this->recordTransaction($gatewaySlug, $data, ['source' => 'reconcile'] + $data);

        Log::info('[Payment] reconcile', [
            'gateway' => $gatewaySlug,
            'order_id' => $order->id,
            'transaction_reference' => $data['transaction_reference'],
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
     * (keyed on the provider transaction reference). Shared by webhook and reconcile.
     * Returns the order to fire a domain event for, or null when nothing notify-worthy
     * changed (duplicate transaction, or an order no longer awaiting payment).
     *
     * @param  array{transaction_reference: string, order_code: int, payment_link_id: ?string, order_id: int, status: string, amount: string}  $data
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
                    'transaction_reference' => $data['transaction_reference'],
                ]);
                throw new PaymentSignatureInvalidException;
            }

            if ($data['status'] === 'success' && $data['transaction_reference'] === '') {
                throw new GatewayUnavailableException($gatewaySlug);
            }

            $duplicate = $data['transaction_reference'] !== '' && PaymentEvent::query()
                ->where('gateway', $gatewaySlug)
                ->where('gateway_transaction_reference', $data['transaction_reference'])
                ->exists();

            if ($duplicate) {
                Log::info('[Payment] duplicate transaction ignored', [
                    'gateway' => $gatewaySlug,
                    'transaction_reference' => $data['transaction_reference'],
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
                $existingEvent = PaymentEvent::query()
                    ->where('gateway', $gatewaySlug)
                    ->where('gateway_transaction_reference', $data['transaction_reference'])
                    ->first();
                if ($existingEvent) {
                    return null;
                }

                // Decision Log:
                // A signed success is persisted before interpreting fulfillment state.
                // This prevents a paid-after-expiry race from existing only in logs.
                $paymentEvent = PaymentEvent::create([
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'gateway' => $gatewaySlug,
                    // Compatibility column now receives the real provider reference;
                    // orderCode and paymentLinkId have dedicated columns.
                    'gateway_transaction_id' => $data['transaction_reference'],
                    'gateway_transaction_reference' => $data['transaction_reference'],
                    'gateway_payment_link_id' => $data['payment_link_id'] ?: null,
                    'gateway_order_code' => $data['order_code'],
                    'amount' => (string) $data['amount'],
                    'currency' => $data['currency'] ?? 'VND',
                    'event_type' => 'payment_succeeded',
                    'occurred_at' => $data['occurred_at'] ?? now(),
                    'safe_metadata' => ['source' => $rawResponse['source'] ?? 'webhook'],
                ]);

                if ($order->status === OrderStatus::Cancelled) {
                    $payment->update([
                        'gateway_transaction_id' => $data['transaction_reference'],
                        'gateway_order_code' => $data['order_code'],
                        'gateway_payment_link_id' => $data['payment_link_id'] ?: null,
                        'status' => PaymentStatus::Paid,
                        'terminal_reason' => 'paid_after_cancellation',
                        'paid_amount' => (string) $data['amount'],
                        'paid_at' => $data['occurred_at'] ?? now(),
                        'raw_response' => $rawResponse,
                    ]);
                    PaymentException::firstOrCreate(
                        ['payment_event_id' => $paymentEvent->id],
                        [
                            'payment_id' => $payment->id,
                            'order_id' => $order->id,
                            'type' => 'PAID_AFTER_CANCELLATION',
                            'status' => 'open',
                            'reason' => 'PayOS verified payment after the local order became cancelled. Stock and voucher were not restored.',
                        ],
                    );

                    return null;
                }

                if ($payment->status === PaymentStatus::Paid) {
                    return null;
                }

                $payment->update([
                    'gateway_transaction_id' => $data['transaction_reference'],
                    'gateway_order_code' => $data['order_code'],
                    'gateway_payment_link_id' => $data['payment_link_id'] ?: null,
                    'status' => PaymentStatus::Paid,
                    'terminal_reason' => null,
                    'paid_amount' => $payment->amount,
                    'paid_at' => $data['occurred_at'] ?? now(),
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
                    'gateway_transaction_id' => $data['transaction_reference'] ?: null,
                    'gateway_order_code' => $data['order_code'],
                    'gateway_payment_link_id' => $data['payment_link_id'] ?: null,
                    'status' => PaymentStatus::Failed,
                    'terminal_reason' => 'gateway_failed',
                    'raw_response' => $rawResponse,
                ]);
            }

            // Failed transaction: notify only while the order is still awaiting payment.
            return in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::PendingConfirmation], true) ? $order : null;
        }, 3);
    }

    private function recordFailedReconciliation(int $orderId, array $data): Order
    {
        return DB::transaction(function () use ($orderId, $data): Order {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->where('order_id', $order->id)->latest('id')->lockForUpdate()->first();

            // A provider lookup happens outside the lock. A verified webhook may have
            // won while it was in flight; terminal money truth must never move back.
            if ($payment && $payment->status === PaymentStatus::Pending) {
                $payment->update([
                    'status' => PaymentStatus::Failed,
                    'terminal_reason' => 'gateway_failed',
                    'gateway_order_code' => $data['order_code'],
                    'gateway_payment_link_id' => $data['payment_link_id'] ?: null,
                    'reconciled_at' => now(),
                    'raw_response' => ['source' => 'reconcile', 'status' => $data['status']],
                ]);
            }

            if (! $payment || $payment->status !== PaymentStatus::Paid) {
                $order->update(['payment_url' => null, 'payment_session_expires_at' => null]);
            }

            return $order->fresh();
        }, 3);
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
}
