<?php

declare(strict_types=1);

namespace App\Actions;

use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use App\Models\VoucherUserCounter;
use Illuminate\Support\Facades\DB;

/**
 * Consume one voucher use for an order. MUST be called inside the order-creation
 * DB transaction: if a cap is exceeded we throw, and the surrounding transaction
 * rolls back the increment we made here.
 *
 * Records a VoucherUsage row so max_usage_per_user is actually enforced (the count
 * is read from this table) and so the use can be refunded on cancel/expiry.
 */
class ConsumeVoucher
{
    public function execute(int $voucherId, int $userId, int $orderId): void
    {
        // Atomic global cap — only succeeds if there's room left.
        $affected = DB::update(
            'UPDATE vouchers SET current_usage = current_usage + 1 WHERE id = ? AND current_usage < max_usage_total',
            [$voucherId]
        );

        if ($affected === 0) {
            throw new VoucherExhaustedException();
        }

        $voucher = Voucher::findOrFail($voucherId);

        // Decision Log:
        // A COUNT(voucher_usages) check is not a concurrency guard. The unique
        // counter row gives PostgreSQL one row to serialize for this entitlement.
        VoucherUserCounter::query()->insertOrIgnore([
            'voucher_id' => $voucherId,
            'user_id' => $userId,
            'used_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $counter = VoucherUserCounter::query()
            ->where('voucher_id', $voucherId)
            ->where('user_id', $userId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($counter->used_count >= $voucher->max_usage_per_user) {
            throw new VoucherNotApplicableException('Bạn đã dùng hết lượt của mã này.');
        }

        $counter->increment('used_count');

        VoucherUsage::create([
            'voucher_id' => $voucherId,
            'user_id'    => $userId,
            'order_id'   => $orderId,
        ]);
    }
}
