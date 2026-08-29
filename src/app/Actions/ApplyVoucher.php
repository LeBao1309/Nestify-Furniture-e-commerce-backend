<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\VoucherType;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\Voucher;

class ApplyVoucher
{
    /**
     * Validate a voucher against a subtotal and compute the discount.
     *
     * Side-effect-free (no usage is consumed) so it is safe for both the cart
     * "apply-voucher" preview and order creation. Actual consumption — incrementing
     * current_usage and recording a VoucherUsage row — happens in {@see ConsumeVoucher}
     * inside the order-creation transaction. Previously this method incremented usage,
     * which meant every cart preview burned a voucher use.
     */
    public function execute(string $code, float $subtotal, int $userId, bool $containsSaleItems = false): array
    {
        $subtotalStr = number_format($subtotal, 2, '.', '');

        $voucher = Voucher::where('code', $code)->active()->first();
        if (! $voucher) {
            throw new VoucherNotApplicableException('Mã giảm giá không tồn tại hoặc đã hết hạn.');
        }

        if ($voucher->expires_at && $voucher->expires_at->isPast()) {
            throw new VoucherNotApplicableException('Mã giảm giá đã hết hạn.');
        }

        if (bccomp($subtotalStr, (string) $voucher->min_order_value, 2) < 0) {
            throw new VoucherNotApplicableException('Đơn hàng chưa đạt giá trị tối thiểu để áp dụng mã.');
        }

        $perUserCount = $voucher->usages()->where('user_id', $userId)->count();
        if ($perUserCount >= $voucher->max_usage_per_user) {
            throw new VoucherNotApplicableException('Bạn đã dùng hết lượt của mã này.');
        }

        if ($voucher->current_usage >= $voucher->max_usage_total) {
            throw new VoucherExhaustedException;
        }

        if ($voucher->starts_at && $voucher->starts_at->isFuture()) {
            throw new VoucherNotApplicableException('Mã giảm giá chưa đến thời gian sử dụng.');
        }

        if (! $voucher->is_public && ! $voucher->claims()->where('user_id', $userId)->exists()) {
            throw new VoucherNotApplicableException('Voucher này không được cấp cho tài khoản của bạn.');
        }

        if ($containsSaleItems && ! $voucher->stack_with_sale) {
            throw new VoucherNotApplicableException('Voucher này không áp dụng cùng sản phẩm đang giảm giá.');
        }

        $discount = $this->calculateDiscount($voucher, $subtotalStr);

        return [
            'voucher_id' => $voucher->id,
            'voucher_code' => $voucher->code,
            'discount_amount' => (float) $discount,
            'final_total' => max(0, $subtotal - (float) $discount),
        ];
    }

    public function calculateDiscount(Voucher $voucher, string $subtotal): string
    {
        if ($voucher->type === VoucherType::Percentage) {
            // VND has no minor unit. Round once, half-up, at the commercial
            // boundary so Order, Payment and the PayOS integer payload stay equal.
            $rawDiscount = bcmul($subtotal, bcdiv((string) $voucher->value, '100', 8), 8);
            $discount = bcadd($rawDiscount, '0.5', 0).'.00';
            if ($voucher->max_discount !== null) {
                $discount = bccomp($discount, (string) $voucher->max_discount, 2) > 0
                    ? (string) $voucher->max_discount
                    : $discount;
            }

            return $discount;
        }

        // Fixed — never discount more than the subtotal
        $value = (string) $voucher->value;

        return bccomp($value, $subtotal, 2) > 0 ? $subtotal : $value;
    }
}
