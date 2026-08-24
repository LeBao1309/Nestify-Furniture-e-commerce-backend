<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\VoucherUsage;
use App\Models\VoucherUserCounter;
use Illuminate\Support\Facades\DB;

/**
 * Refund a voucher use when an order that consumed it is cancelled or expires.
 * Without this, abandoned/cancelled orders permanently burn voucher capacity
 * (both the global current_usage and the per-user allotment).
 *
 * Idempotent: it decrements current_usage only by the number of usage rows that
 * actually existed for this order, so calling it twice (e.g. cancel then expiry
 * sweep) can't over-refund.
 */
class ReleaseVoucher
{
    public function execute(int $voucherId, int $orderId): void
    {
        $usage = VoucherUsage::query()->where('voucher_id', $voucherId)
            ->where('order_id', $orderId)
            ->lockForUpdate()
            ->first();

        if (! $usage) {
            return;
        }

        $userId = $usage->user_id;
        $deleted = $usage->delete() ? 1 : 0;

        if ($deleted > 0) {
            $counter = VoucherUserCounter::query()
                ->where('voucher_id', $voucherId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();
            if ($counter) {
                $counter->update(['used_count' => max(0, $counter->used_count - 1)]);
            }
            DB::update(
                'UPDATE vouchers
                 SET current_usage = CASE WHEN current_usage < ? THEN 0 ELSE current_usage - ? END
                 WHERE id = ?',
                [$deleted, $deleted, $voucherId]
            );
        }
    }
}
