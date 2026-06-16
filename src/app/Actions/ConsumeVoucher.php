<?php

declare(strict_types=1);

namespace App\Actions;

use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\Voucher;
use App\Models\VoucherUsage;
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

        // Per-user cap, re-checked here (inside the consuming transaction) to narrow
        // the validate→consume race window. Throwing rolls back the increment above.
        $voucher      = Voucher::findOrFail($voucherId);
        $perUserCount = VoucherUsage::where('voucher_id', $voucherId)
            ->where('user_id', $userId)
            ->count();

        if ($perUserCount >= $voucher->max_usage_per_user) {
            throw new VoucherNotApplicableException('Bạn đã dùng hết lượt của mã này.');
        }

        VoucherUsage::create([
            'voucher_id' => $voucherId,
            'user_id'    => $userId,
            'order_id'   => $orderId,
        ]);
    }
}
