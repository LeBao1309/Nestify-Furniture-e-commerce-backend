<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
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
                            ->with('items')
                            ->lockForUpdate()
                            ->find($candidate->id);

                        if (
                            ! $order
                            || $order->status !== OrderStatus::PendingPayment
                            || $order->created_at->gte(now()->subMinutes(30))
                        ) {
                            return;
                        }

                        foreach ($order->items as $item) {
                            if ($item->variant_id) {
                                $this->releaseInventory->execute($item->variant_id, $item->quantity);
                            }
                        }

                        // Refund the voucher use so an abandoned order doesn't burn capacity.
                        if ($order->voucher_id) {
                            $this->releaseVoucher->execute($order->voucher_id, $order->id);
                        }

                        $order->update(['status' => OrderStatus::Cancelled]);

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
