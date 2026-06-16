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
     * Uses chunk() to avoid loading all expired orders into memory at once.
     */
    public function execute(): void
    {
        Order::expired()
            ->with('items')
            ->chunk(100, function ($orders) {
                foreach ($orders as $order) {
                    DB::transaction(function () use ($order) {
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
                            'user_id'  => $order->user_id,
                            'items'    => $order->items->count(),
                        ]);
                    });
                }
            });
    }
}
