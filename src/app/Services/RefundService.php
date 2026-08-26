<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\ReleaseFlashSale;
use App\Actions\ReleaseInventory;
use App\Actions\ReleaseVoucher;
use App\Actions\RestockInventory;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReturnRequestStatus;
use App\Exceptions\PaymentNotFoundException;
use App\Exceptions\RefundConflictException;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentException;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RefundService
{
    public function __construct(
        private readonly RestockInventory $restockInventory,
        private readonly ReleaseInventory $releaseInventory,
        private readonly ReleaseVoucher $releaseVoucher,
        private readonly ReleaseFlashSale $releaseFlashSale,
    ) {}

    public function requestDirect(Order $order, string $amount, ?string $reason, string $idempotencyKey, User $actor): Refund
    {
        return DB::transaction(function () use ($order, $amount, $reason, $idempotencyKey, $actor): Refund {
            [$lockedOrder, $payment] = $this->lockOrderThenPayment($order->id);
            $stockWasCommitted = in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true)
                || in_array($lockedOrder->status, [OrderStatus::Paid, OrderStatus::Processing], true);

            $replay = $this->existingIdempotentRefund($payment, $amount, $reason, $idempotencyKey, 'direct');
            if ($replay) {
                return $replay;
            }

            if (! in_array($lockedOrder->status, [OrderStatus::PendingConfirmation, OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Processing], true)) {
                throw new RefundConflictException(match ($lockedOrder->status) {
                    OrderStatus::Shipped, OrderStatus::DeliveryFailed => 'Không thể hoàn trực tiếp khi kiện hàng chưa về kho.',
                    OrderStatus::Delivered => 'Hoàn tiền đơn đã giao phải đi qua quy trình nhận và kiểm tra hàng trả.',
                    default => 'Trạng thái đơn hàng không an toàn cho hoàn tiền trực tiếp.',
                }, 'UNSAFE_REFUND_CONTEXT');
            }

            $refund = $this->reserveRefund($lockedOrder, $payment, $amount, $reason, $idempotencyKey, $actor, 'direct');
            if (! $refund->wasRecentlyCreated) {
                return $refund;
            }

            $this->reversePreShipmentOrder($lockedOrder, $stockWasCommitted);
            $previous = $lockedOrder->status->value;
            $lockedOrder->update(['status' => OrderStatus::Cancelled]);
            $this->writeAudit($actor, 'refund.requested', $refund, [], ['amount' => $refund->amount, 'context' => 'direct']);
            AuditLog::create([
                'user_id' => $actor->id, 'action' => 'order.cancel', 'entity_type' => 'order', 'entity_id' => $lockedOrder->id,
                'old_values' => ['status' => $previous],
                'new_values' => ['status' => OrderStatus::Cancelled->value, 'reason' => $reason, 'refund_id' => $refund->id],
                'ip_address' => request()->ip(),
            ]);

            return $refund->fresh();
        });
    }

    /** Called while OrderService already owns the order lock and has reversed stock/voucher. */
    public function requestForCancellation(Order $order, ?string $reason, ?User $actor): ?Refund
    {
        $payment = Payment::query()->where('order_id', $order->id)->latest('id')->lockForUpdate()->first();
        if (! $payment) {
            return null;
        }
        if ($payment->gateway === 'cod' && $payment->status === PaymentStatus::Pending) {
            $payment->update(['status' => PaymentStatus::Failed, 'terminal_reason' => 'order_cancelled']);

            return null;
        }
        if ($payment->gateway !== 'payos' || ! in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true)) {
            return null;
        }

        $available = $this->availableAmount($payment);
        if (bccomp($available, '0', 2) <= 0) {
            return $payment->refunds()->oldest('id')->first();
        }

        $key = "order:{$order->id}:cancellation-refund";
        $refund = $this->reserveRefund($order, $payment, $available, $reason ?? 'customer_cancellation', $key, $actor, 'cancellation');
        if ($refund->wasRecentlyCreated) {
            $this->writeAudit($actor, 'refund.requested', $refund, [], ['amount' => $refund->amount, 'context' => 'cancellation']);
        }

        return $refund;
    }

    public function requestForReturn(int $returnRequestId, ?string $reason, string $idempotencyKey, User $actor): ReturnRequest
    {
        $orderId = ReturnRequest::query()->whereKey($returnRequestId)->value('order_id');
        abort_unless($orderId, 404);

        return DB::transaction(function () use ($returnRequestId, $orderId, $reason, $idempotencyKey, $actor): ReturnRequest {
            [$order, $payment] = $this->lockOrderThenPayment((int) $orderId);
            $return = ReturnRequest::query()->whereKey($returnRequestId)->lockForUpdate()->firstOrFail();
            $available = $this->availableAmount($payment);
            $requestedAmount = bccomp($available, '0', 2) > 0 ? $available : (string) $return->refund_amount;
            $replay = $this->existingIdempotentRefund($payment, $requestedAmount, $reason ?? 'Hoàn tiền đổi trả', $idempotencyKey, 'return');
            if ($replay && $return->status === ReturnRequestStatus::RefundPending) {
                return $return;
            }
            if ($return->status === ReturnRequestStatus::RefundPending) {
                throw new RefundConflictException('Yêu cầu đổi trả đã có một khoản hoàn khác.', 'REFUND_IDEMPOTENCY_CONFLICT');
            }
            if ($return->status !== ReturnRequestStatus::Received) {
                throw new RefundConflictException('Chỉ ghi nhận hoàn tiền sau khi đã nhận và kiểm tra hàng.', 'RETURN_NOT_RECEIVED');
            }
            if (bccomp((string) $order->total, '0', 2) === 0) {
                $return->update(['status' => ReturnRequestStatus::Completed, 'completed_at' => now()]);

                return $return;
            }

            if (bccomp($available, '0', 2) <= 0) {
                throw new RefundConflictException('Thanh toán không còn số tiền có thể hoàn.', 'NO_REFUNDABLE_BALANCE');
            }
            $refund = $this->reserveRefund($order, $payment, $available, $reason ?? 'Hoàn tiền đổi trả', $idempotencyKey, $actor, 'return');
            $return->update(['status' => ReturnRequestStatus::RefundPending, 'refund_amount' => $refund->amount, 'refund_recorded_at' => now()]);
            $this->writeAudit($actor, 'refund.requested', $refund, [], ['amount' => $refund->amount, 'context' => 'return']);

            return $return->fresh();
        });
    }

    public function complete(Refund $refund, string $reference, ?string $note, User $actor): Refund
    {
        return DB::transaction(function () use ($refund, $reference, $note, $actor): Refund {
            [$order, $payment] = $this->lockOrderThenPayment($refund->order_id);
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === RefundStatus::Succeeded) {
                if (! hash_equals((string) $locked->external_reference, $reference)) {
                    throw new RefundConflictException('Khoản hoàn đã hoàn tất với mã tham chiếu khác.', 'REFUND_ALREADY_COMPLETED');
                }

                return $locked;
            }
            if (! in_array($locked->status, [RefundStatus::Processing, RefundStatus::NeedsReview], true)) {
                throw new RefundConflictException('Khoản hoàn không ở trạng thái có thể hoàn tất.', 'REFUND_STATE_CONFLICT');
            }
            $this->requireVerifiedPayoutDestination($locked);

            $oldStatus = $locked->status->value;
            $now = now();
            $locked->update([
                'status' => RefundStatus::Succeeded, 'processing_at' => $locked->processing_at ?? $now,
                'external_reference' => $reference, 'completed_by' => $actor->id, 'completed_at' => $now,
                'failure_reason' => null, 'failed_at' => null, 'failed_by' => null, 'needs_review_at' => null,
            ]);
            $this->syncPaymentSummary($payment, $now, $reference, $note, $actor);

            $return = ReturnRequest::query()->where('order_id', $order->id)->where('status', ReturnRequestStatus::RefundPending)->lockForUpdate()->first();
            if ($return) {
                $return->update(['status' => ReturnRequestStatus::Completed, 'refund_reference' => $reference, 'completed_at' => $now]);
            }
            PaymentException::query()->where('refund_id', $locked->id)->where('status', 'refund_pending')->lockForUpdate()->get()
                ->each->update(['status' => 'resolved', 'resolution' => 'refunded', 'resolution_note' => $note, 'resolved_by' => $actor->id, 'resolved_at' => $now]);
            $this->writeAudit($actor, 'refund.succeeded', $locked, ['status' => $oldStatus], ['status' => RefundStatus::Succeeded->value, 'reference' => $reference, 'note' => $note]);

            return $locked->fresh(['requestedBy', 'completedBy']);
        }, 3);
    }

    public function startProcessing(Refund $refund, User $actor): Refund
    {
        return DB::transaction(function () use ($refund, $actor): Refund {
            [, $payment] = $this->lockOrderThenPayment($refund->order_id);
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === RefundStatus::Processing) {
                return $locked;
            }
            if (! in_array($locked->status, [RefundStatus::Requested, RefundStatus::Failed], true)) {
                throw new RefundConflictException('Khoản hoàn không thể bắt đầu chuyển tiền.', 'REFUND_STATE_CONFLICT');
            }
            $this->requireVerifiedPayoutDestination($locked);
            if ($locked->status === RefundStatus::Failed && bccomp((string) $locked->amount, $this->availableAmount($payment), 2) > 0) {
                throw new RefundConflictException('Số dư hoàn tiền đã được khoản hoàn khác sử dụng.', 'REFUND_EXCEEDS_PAYMENT');
            }
            $old = $locked->status->value;
            $locked->update([
                'status' => RefundStatus::Processing,
                'processing_at' => now(),
                'failed_at' => null,
                'failed_by' => null,
                'failure_reason' => null,
                'needs_review_at' => null,
            ]);
            $this->syncReservedSummary($payment);
            $this->writeAudit($actor, 'refund.processing', $locked, ['status' => $old], ['status' => RefundStatus::Processing->value]);

            return $locked->fresh();
        }, 3);
    }

    public function markFailed(Refund $refund, string $reason, User $actor): Refund
    {
        return $this->finishAttempt($refund, RefundStatus::Failed, $actor, $reason, null);
    }

    public function markNeedsReview(Refund $refund, ?string $reference, string $note, User $actor): Refund
    {
        return $this->finishAttempt($refund, RefundStatus::NeedsReview, $actor, $note, $reference);
    }

    public function cancel(Refund $refund, string $reason, User $actor): Refund
    {
        return DB::transaction(function () use ($refund, $reason, $actor): Refund {
            [, $payment] = $this->lockOrderThenPayment($refund->order_id);
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === RefundStatus::Cancelled) {
                return $locked;
            }
            if ($locked->status !== RefundStatus::Requested) {
                throw new RefundConflictException('Chỉ có thể huỷ nghĩa vụ chưa bắt đầu chuyển tiền.', 'REFUND_STATE_CONFLICT');
            }
            $locked->update(['status' => RefundStatus::Cancelled, 'failure_reason' => $reason]);
            $this->syncReservedSummary($payment);
            $this->writeAudit($actor, 'refund.cancelled', $locked, ['status' => RefundStatus::Requested->value], ['status' => RefundStatus::Cancelled->value, 'reason' => $reason]);

            return $locked->fresh();
        }, 3);
    }

    private function finishAttempt(Refund $refund, RefundStatus $target, User $actor, string $reason, ?string $reference): Refund
    {
        return DB::transaction(function () use ($refund, $target, $actor, $reason, $reference): Refund {
            [, $payment] = $this->lockOrderThenPayment($refund->order_id);
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === $target) {
                return $locked;
            }
            if ($locked->status !== RefundStatus::Processing) {
                throw new RefundConflictException('Chỉ cập nhật kết quả cho khoản hoàn đang xử lý.', 'REFUND_STATE_CONFLICT');
            }
            $now = now();
            $locked->update([
                'status' => $target,
                'external_reference' => $reference,
                'failure_reason' => $reason,
                'failed_at' => $target === RefundStatus::Failed ? $now : null,
                'failed_by' => $actor->id,
                'needs_review_at' => $target === RefundStatus::NeedsReview ? $now : null,
            ]);
            $this->syncReservedSummary($payment);
            $this->writeAudit($actor, 'refund.'.$target->value, $locked, ['status' => RefundStatus::Processing->value], ['status' => $target->value, 'reason' => $reason, 'reference' => $reference]);

            return $locked->fresh();
        }, 3);
    }

    public function requestForPaymentException(PaymentException $exception, string $idempotencyKey, ?string $note, User $actor): Refund
    {
        return DB::transaction(function () use ($exception, $idempotencyKey, $note, $actor): Refund {
            [$order, $payment] = $this->lockOrderThenPayment($exception->order_id);
            $lockedException = PaymentException::query()->whereKey($exception->id)->lockForUpdate()->firstOrFail();
            if ($lockedException->status === 'refund_pending' && $lockedException->refund_id) {
                return Refund::findOrFail($lockedException->refund_id);
            }
            if ($lockedException->status !== 'open' || $lockedException->type !== 'PAID_AFTER_CANCELLATION') {
                throw new RefundConflictException('Ngoại lệ thanh toán này không thể xử lý bằng hoàn tiền.', 'PAYMENT_EXCEPTION_STATE_CONFLICT');
            }
            $available = $this->availableAmount($payment);
            $refund = $this->reserveRefund($order, $payment, $available, $note ?? 'Hoàn tiền thanh toán đến sau khi huỷ', $idempotencyKey, $actor, 'payment_exception');
            $lockedException->update(['status' => 'refund_pending', 'refund_id' => $refund->id, 'resolution' => 'refund', 'resolution_note' => $note]);
            $this->writeAudit($actor, 'payment_exception.refund_requested', $lockedException, ['status' => 'open'], ['status' => 'refund_pending', 'refund_id' => $refund->id]);

            return $refund;
        }, 3);
    }

    /** @return array{Order, Payment} */
    private function lockOrderThenPayment(int $orderId): array
    {
        // Decision Log:
        // All refund/financial mutations acquire Order then Payment then Refund.
        // A single order prevents inverse lock ordering and serializes capacity checks.
        $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
        $payment = Payment::query()->where('order_id', $order->id)->latest('id')->lockForUpdate()->first();
        if (! $payment) {
            throw new PaymentNotFoundException;
        }

        return [$order, $payment];
    }

    private function requireVerifiedPayoutDestination(Refund $refund): void
    {
        // Decision Log:
        // Refund money cannot leave the store until the customer-owned destination
        // has been submitted and verified. Shipping/payment metadata is not a safe
        // substitute for an explicitly confirmed beneficiary account.
        $detail = $refund->payoutDetail()->lockForUpdate()->first();
        if (! $detail || $detail->status !== 'verified') {
            throw new RefundConflictException('Tài khoản nhận hoàn chưa được khách cung cấp và xác minh.', 'REFUND_PAYOUT_DESTINATION_NOT_VERIFIED');
        }
    }

    private function reserveRefund(Order $order, Payment $payment, string $amount, ?string $reason, string $key, ?User $actor, string $context): Refund
    {
        $normalized = bcadd($amount, '0', 2);
        $fingerprint = $this->fingerprint($normalized, $reason, $context);
        $existing = $this->existingIdempotentRefund($payment, $normalized, $reason, $key, $context);
        if ($existing) {
            return $existing;
        }

        // Decision Log:
        // Payment is locked before summing capacity, so concurrent refunds cannot
        // both reserve the same remaining paid amount. Legacy-unknown consumes
        // capacity conservatively because transfer proof is unavailable.
        $available = $this->availableAmount($payment);
        if (bccomp($normalized, '0', 2) <= 0 || bccomp($normalized, $available, 2) > 0) {
            throw new RefundConflictException('Số tiền hoàn vượt quá số tiền đã thanh toán còn lại.', 'REFUND_EXCEEDS_PAYMENT');
        }
        if ($context === 'direct' && bccomp($normalized, $available, 2) !== 0) {
            throw new RefundConflictException('Hiện tại chỉ hỗ trợ hoàn toàn bộ đơn hàng.', 'PARTIAL_REFUND_UNSUPPORTED');
        }

        $refund = Refund::create([
            'order_id' => $order->id, 'payment_id' => $payment->id, 'amount' => $normalized,
            'currency' => 'VND', 'status' => RefundStatus::Requested, 'reason' => $reason,
            'idempotency_key' => $key, 'request_fingerprint' => $fingerprint,
            'requested_by' => $actor?->id, 'requested_at' => now(),
        ]);
        $this->syncReservedSummary($payment);

        return $refund;
    }

    private function existingIdempotentRefund(Payment $payment, string $amount, ?string $reason, string $key, string $context): ?Refund
    {
        $existing = Refund::query()->where('payment_id', $payment->id)->where('idempotency_key', $key)->lockForUpdate()->first();
        if (! $existing) {
            return null;
        }
        if (! hash_equals($existing->request_fingerprint, $this->fingerprint(bcadd($amount, '0', 2), $reason, $context))) {
            throw new RefundConflictException('Khoá idempotency đã được dùng cho một yêu cầu hoàn tiền khác.', 'REFUND_IDEMPOTENCY_CONFLICT');
        }

        return $existing;
    }

    private function fingerprint(string $amount, ?string $reason, string $context): string
    {
        return hash('sha256', json_encode(['amount' => $amount, 'reason' => trim((string) $reason), 'context' => $context], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function availableAmount(Payment $payment): string
    {
        $reserved = (string) Refund::query()->where('payment_id', $payment->id)
            ->whereIn('status', array_map(fn (RefundStatus $status) => $status->value, RefundStatus::consumingCapacity()))
            ->sum('amount');

        return bcsub((string) $payment->paid_amount, $reserved, 2);
    }

    private function reversePreShipmentOrder(Order $order, bool $committed): void
    {
        $order->loadMissing('items');
        foreach ($order->items as $item) {
            if (! $item->variant_id) {
                continue;
            }
            $this->releaseFlashSale->execute($order->id, $item->variant_id);
            if ($committed) {
                $this->restockInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:restock:{$item->variant_id}", $order->id, 'full_refund');
            } else {
                $this->releaseInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:release:{$item->variant_id}", $order->id, 'full_refund');
            }
        }
        if ($order->voucher_id) {
            $this->releaseVoucher->execute($order->voucher_id, $order->id);
        }
    }

    private function syncReservedSummary(Payment $payment): void
    {
        // Payment summary means money proven transferred. Open obligations reserve
        // capacity through Refund rows but must not claim the customer was refunded.
        $total = Refund::query()->where('payment_id', $payment->id)
            ->where('status', RefundStatus::Succeeded->value)->sum('amount');
        $status = bccomp((string) $total, '0', 2) === 0
            ? PaymentStatus::Paid
            : (bccomp((string) $total, (string) $payment->paid_amount, 2) >= 0 ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded);
        $payment->update([
            'refunded_amount' => $total,
            'status' => $status,
            'refunded_at' => bccomp((string) $total, '0', 2) > 0 ? now() : null,
        ]);
    }

    private function syncPaymentSummary(Payment $payment, $now, string $reference, ?string $note, User $actor): void
    {
        $this->syncReservedSummary($payment);
        $payment->update([
            'manual_refund_completed_at' => $now, 'manual_refund_completed_by' => $actor->id,
            'manual_refund_reference' => $reference, 'manual_refund_note' => $note,
        ]);
    }

    private function writeAudit(?User $actor, string $action, $entity, array $old, array $new): void
    {
        AuditLog::create([
            'user_id' => $actor?->id, 'action' => $action,
            'entity_type' => $entity instanceof Refund ? 'refund' : 'payment_exception',
            'entity_id' => $entity->id, 'old_values' => $old, 'new_values' => $new,
            'ip_address' => request()->ip(),
        ]);
    }
}
