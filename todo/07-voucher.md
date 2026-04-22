# 07 — Voucher

> **Phụ thuộc:** `01-foundation`, `02-auth`, `05-order`
> **Complexity:** M

---

## Artisan setup commands

```bash
php artisan make:request Voucher/CreateVoucherRequest
php artisan make:resource VoucherResource
touch app/Services/VoucherService.php
touch app/Actions/ApplyVoucher.php
touch app/DTOs/VoucherApplyDTO.php
touch app/Exceptions/VoucherExhaustedException.php
touch app/Exceptions/VoucherNotApplicableException.php
```

---

## Response contract

```json
// POST /api/cart/apply-voucher → 200 (preview)
{
  "data": {
    "voucher_code": "SUMMER20",
    "discount_amount": "300000.00",
    "total_after": "1200000.00"
  }
}

// Error: voucher hết
{ "error": { "code": "VOUCHER_EXHAUSTED", "message": "Voucher đã hết lượt sử dụng." } }
{ "error": { "code": "VOUCHER_NOT_APPLICABLE", "message": "Đơn hàng không đủ điều kiện áp dụng voucher." } }
```

---

## Layer checklist

### Action: ApplyVoucher

**Artisan:** `touch app/Actions/ApplyVoucher.php`

**Tại sao:** Logic apply voucher dùng ở cả `OrderService::create()` và `CartController::applyVoucher()` (preview). Tách thành Action để reuse.

**Cách làm:**
```php
class ApplyVoucher
{
    public function execute(string $code, User $user, string $subtotal): Voucher
    {
        $voucher = Voucher::where('code', $code)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>=', now())
            ->firstOrFail();

        // Check min order amount
        if ($voucher->min_order_amount && bccomp($subtotal, $voucher->min_order_amount, 2) < 0) {
            throw new VoucherNotApplicableException("Đơn hàng tối thiểu {$voucher->min_order_amount}đ.");
        }

        // Check per-user limit
        $userUsageCount = VoucherUsage::where('voucher_id', $voucher->id)
            ->where('user_id', $user->id)
            ->count();

        if ($voucher->max_usage_per_user && $userUsageCount >= $voucher->max_usage_per_user) {
            throw new VoucherNotApplicableException('Bạn đã dùng voucher này rồi.');
        }

        // Atomic increment — check quota
        $affected = DB::update("
            UPDATE vouchers SET current_usage = current_usage + 1
            WHERE id = ? AND current_usage < max_usage_total
        ", [$voucher->id]);

        if ($affected === 0) {
            throw new VoucherExhaustedException();
        }

        return $voucher->fresh();
    }

    public function calculateDiscount(Voucher $voucher, string $subtotal): string
    {
        if ($voucher->type === 'percentage') {
            $discount = bcmul($subtotal, bcdiv($voucher->value, '100', 4), 2);
            if ($voucher->max_discount) {
                $discount = min($discount, $voucher->max_discount);
            }
            return $discount;
        }
        return min($voucher->value, $subtotal); // fixed — không discount nhiều hơn subtotal
    }
}
```

**Kết quả hoàn thành:**
- [ ] Atomic UPDATE check quota — không dùng SELECT rồi UPDATE riêng
- [ ] `bccomp`, `bcmul`, `bcdiv` cho decimal math — không dùng float
- [ ] Check per-user limit trước khi atomic increment

**Optimize:** Check cheap validations (status, date) trước expensive validations (DB count, atomic update).

---

### Service: VoucherService

**Artisan:** Tạo thủ công: `touch app/Services/VoucherService.php`

**Tại sao:** Admin CRUD cho vouchers. Logic apply thuộc Action, không thuộc Service này.

**Cách làm:**
```php
class VoucherService
{
    public function create(array $data): Voucher
    {
        return Voucher::create($data);
    }

    public function preview(string $code, User $user, string $subtotal): array
    {
        // Gọi ApplyVoucher nhưng KHÔNG commit — chỉ preview
        // NOTE: preview không consume quota, rollback sau khi calculate
        $voucher = Voucher::where('code', $code)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>=', now())
            ->firstOrFail();

        $applyVoucher = app(ApplyVoucher::class);
        $discount = $applyVoucher->calculateDiscount($voucher, $subtotal);

        return [
            'voucher_code'    => $code,
            'discount_amount' => $discount,
            'total_after'     => bcsub($subtotal, $discount, 2),
        ];
    }
}
```

**Kết quả hoàn thành:**
- [ ] Preview không tăng `current_usage`
- [ ] CRUD voucher chỉ admin có `manage_vouchers` permission

**Optimize:** Preview không gọi atomic UPDATE — chỉ validate và calculateDiscount. Tránh lock DB row khi user chỉ xem preview.

---

## Acceptance criteria

- [ ] Voucher hết quota → 409 `VOUCHER_EXHAUSTED`
- [ ] Voucher không đủ điều kiện → 400 `VOUCHER_NOT_APPLICABLE`
- [ ] 2 user apply cùng lúc voucher còn 1 quota → chỉ 1 success (atomic)
- [ ] Preview `/cart/apply-voucher` không consume quota
