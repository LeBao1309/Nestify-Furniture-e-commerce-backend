<?php
namespace App\Actions;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\Voucher;
use App\Enums\VoucherType;
use Illuminate\Support\Facades\DB;

class ApplyVoucher
{
    public function execute(string $code, float $subtotal, int $userId): array
    {
        $voucher = Voucher::where('code', $code)->active()->first();
        if (! $voucher) throw new VoucherNotApplicableException('Mã giảm giá không tồn tại hoặc đã hết hạn.');
        if ($subtotal < $voucher->min_order_value) throw new VoucherNotApplicableException('Đơn hàng chưa đạt giá trị tối thiểu để áp dụng mã.');
        if ($voucher->expires_at && $voucher->expires_at->isPast()) throw new VoucherNotApplicableException('Mã giảm giá đã hết hạn.');

        $perUserCount = $voucher->usages()->where('user_id', $userId)->count();
        if ($perUserCount >= $voucher->max_usage_per_user) throw new VoucherNotApplicableException('Bạn đã dùng hết lượt của mã này.');

        $affected = DB::update(
            'UPDATE vouchers SET current_usage = current_usage + 1 WHERE id = ? AND current_usage < max_usage_total',
            [$voucher->id]
        );
        if ($affected === 0) throw new VoucherExhaustedException();

        $discount = $voucher->type === VoucherType::Percentage
            ? min($subtotal * $voucher->value / 100, $voucher->max_discount ?? PHP_INT_MAX)
            : $voucher->value;

        return ['voucher_id' => $voucher->id, 'discount_amount' => (float) round($discount, 2)];
    }
}
