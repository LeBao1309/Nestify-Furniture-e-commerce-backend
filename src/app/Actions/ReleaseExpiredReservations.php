<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReleaseExpiredReservations
{
    public function __construct(
        private readonly ReleaseInventory $releaseInventory,
        private readonly ReleaseVoucher $releaseVoucher,
    ) {}

    /**
     * Find orders stuck in pending_payment > 30 minutes and:
     * 1. Release reserved inventory for each order item
     * 2. Mark the order as cancelled
     *
     * Uses chunkById() to avoid loading all expired orders into memory at once.
     */
    public function execute(): void
    {
        Order::expired()
            ->select('id')
            ->chunkById(100, function ($orders) {
                foreach ($orders as $candidate) {
                    DB::transaction(function () use ($candidate) {
                        // The outer query is only a candidate scan. Re-read under a
                        // row lock and re-check after acquiring it so concurrent
                        // schedulers/payment transitions cannot release the same hold.
                        $order = Order::query()
                            ->with(['items', 'latestPayment'])
                            ->lockForUpdate()
                            ->find($candidate->id);

                        if (
                            ! $order
                            || ! in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::PendingConfirmation], true)
                            || $order->created_at->gte(now()->subMinutes(30))
                        ) {
                            return;
                        }

                        $payment = Payment::query()->where('order_id', $order->id)->latest('id')->lockForUpdate()->first();
                        if ($order->status === OrderStatus::PendingConfirmation
                            && ($order->payment_method !== 'payos'
                                || ! in_array($payment?->status, [PaymentStatus::Pending, PaymentStatus::Failed], true))) {
                            return;
                        }

                        foreach ($order->items as $item) {
                            if ($item->variant_id) {
                                $this->releaseInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:release:{$item->variant_id}", $order->id, 'reservation_expired');
                            }
                        }

                        // Refund the voucher use so an abandoned order doesn't burn capacity.
                        if ($order->voucher_id) {
                            $this->releaseVoucher->execute($order->voucher_id, $order->id);
                        }

                        $order->update(['status' => OrderStatus::Cancelled]);
                        if ($payment?->status === PaymentStatus::Pending) {
                            $payment->update(['status' => PaymentStatus::Failed, 'terminal_reason' => 'reservation_expired']);
                        } elseif ($payment?->status === PaymentStatus::Failed && ! $payment->terminal_reason) {
                            $payment->update(['terminal_reason' => 'reservation_expired']);
                        }

                        Log::info('[Order] Released expired reservation', [
                            'order_id' => $order->id,
                            'user_id' => $order->user_id,
                            'items' => $order->items->count(),
                        ]);
                    });
                }
            });
    }
}
