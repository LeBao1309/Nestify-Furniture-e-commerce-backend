<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\VoucherUsage;
use App\Models\VoucherUserCounter;
use App\Models\Voucher;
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
        $usageUserId = VoucherUsage::query()->where('voucher_id', $voucherId)
            ->where('order_id', $orderId)
            ->value('user_id');

        if (! $usageUserId) {
            return;
        }

        // Decision Log:
        // Consume and release both lock Voucher -> user counter -> usage. The old
        // inverse Counter -> Voucher order could deadlock checkout vs cancellation.
        Voucher::query()->whereKey($voucherId)->lockForUpdate()->firstOrFail();
        $counter = VoucherUserCounter::query()
            ->where('voucher_id', $voucherId)
            ->where('user_id', $usageUserId)
            ->lockForUpdate()
            ->first();
        $usage = VoucherUsage::query()->where('voucher_id', $voucherId)
            ->where('order_id', $orderId)
            ->lockForUpdate()
            ->first();
        if (! $usage) return;

        $deleted = $usage->delete() ? 1 : 0;

        if ($deleted > 0) {
            if ($counter) {
                if ($counter->used_count < 1) {
                    throw new \RuntimeException("Voucher counter {$voucherId}/{$usageUserId} is inconsistent.");
                }
                $counter->decrement('used_count');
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
