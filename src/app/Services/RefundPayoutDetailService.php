<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RefundStatus;
use App\Exceptions\RefundConflictException;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Refund;
use App\Models\RefundPayoutDetail;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RefundPayoutDetailService
{
    public function submit(Refund $refund, User $customer, array $data): RefundPayoutDetail
    {
        return DB::transaction(function () use ($refund, $customer, $data): RefundPayoutDetail {
            $order = Order::query()->whereKey($refund->order_id)->lockForUpdate()->firstOrFail();
            abort_unless($order->user_id === $customer->id, 403, 'Không có quyền cập nhật khoản hoàn này.');

            $lockedRefund = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! in_array($lockedRefund->status, [RefundStatus::Requested, RefundStatus::Failed], true)) {
                throw new RefundConflictException('Không thể thay đổi tài khoản sau khi đã bắt đầu chuyển tiền.', 'REFUND_PAYOUT_DETAILS_LOCKED');
            }

            $existing = RefundPayoutDetail::query()->where('refund_id', $lockedRefund->id)->lockForUpdate()->first();
            if ($existing && $existing->status !== 'correction_required') {
                throw new RefundConflictException('Thông tin nhận hoàn đã được gửi và đang chờ xử lý.', 'REFUND_PAYOUT_DETAILS_ALREADY_SUBMITTED');
            }

            $attributes = [
                'bank_name' => trim($data['bank_name']),
                'account_holder_name' => trim($data['account_holder_name']),
                'account_number' => $data['account_number'],
                'account_number_last4' => substr($data['account_number'], -4),
                'status' => 'submitted',
                'correction_reason' => null,
                'submitted_at' => now(),
                'verified_by' => null,
                'verified_at' => null,
                'correction_requested_by' => null,
                'correction_requested_at' => null,
            ];

            $detail = RefundPayoutDetail::updateOrCreate(['refund_id' => $lockedRefund->id], $attributes);
            $this->audit($customer, 'refund.payout_details_submitted', $lockedRefund, [
                'bank_name' => $attributes['bank_name'],
                'account_number_last4' => $attributes['account_number_last4'],
            ]);

            return $detail->fresh();
        }, 3);
    }

    public function verify(Refund $refund, User $actor): RefundPayoutDetail
    {
        return DB::transaction(function () use ($refund, $actor): RefundPayoutDetail {
            Order::query()->whereKey($refund->order_id)->lockForUpdate()->firstOrFail();
            $lockedRefund = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! in_array($lockedRefund->status, [RefundStatus::Requested, RefundStatus::Failed], true)) {
                throw new RefundConflictException('Khoản hoàn đã bắt đầu xử lý nên không thể xác minh lại tài khoản.', 'REFUND_PAYOUT_DETAILS_LOCKED');
            }

            $detail = RefundPayoutDetail::query()->where('refund_id', $lockedRefund->id)->lockForUpdate()->first();
            if (! $detail) {
                throw new RefundConflictException('Khách hàng chưa cung cấp tài khoản nhận hoàn.', 'REFUND_PAYOUT_DETAILS_MISSING');
            }
            if ($detail->status === 'verified') {
                return $detail;
            }
            if ($detail->status !== 'submitted') {
                throw new RefundConflictException('Thông tin nhận hoàn chưa sẵn sàng để xác minh.', 'REFUND_PAYOUT_DETAILS_STATE_CONFLICT');
            }

            $detail->update(['status' => 'verified', 'verified_by' => $actor->id, 'verified_at' => now()]);
            $this->audit($actor, 'refund.payout_details_verified', $lockedRefund, [
                'bank_name' => $detail->bank_name,
                'account_number_last4' => $detail->account_number_last4,
            ]);

            return $detail->fresh('verifier:id,name');
        }, 3);
    }

    public function requestCorrection(Refund $refund, User $actor, string $reason): RefundPayoutDetail
    {
        return DB::transaction(function () use ($refund, $actor, $reason): RefundPayoutDetail {
            Order::query()->whereKey($refund->order_id)->lockForUpdate()->firstOrFail();
            $lockedRefund = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! in_array($lockedRefund->status, [RefundStatus::Requested, RefundStatus::Failed], true)) {
                throw new RefundConflictException('Không thể yêu cầu sửa tài khoản sau khi đã bắt đầu chuyển tiền.', 'REFUND_PAYOUT_DETAILS_LOCKED');
            }

            $detail = RefundPayoutDetail::query()->where('refund_id', $lockedRefund->id)->lockForUpdate()->first();
            if (! $detail) {
                throw new RefundConflictException('Khách hàng chưa cung cấp tài khoản nhận hoàn.', 'REFUND_PAYOUT_DETAILS_MISSING');
            }
            if ($detail->status === 'correction_required' && hash_equals((string) $detail->correction_reason, $reason)) {
                return $detail;
            }

            $detail->update([
                'status' => 'correction_required',
                'correction_reason' => $reason,
                'verified_by' => null,
                'verified_at' => null,
                'correction_requested_by' => $actor->id,
                'correction_requested_at' => now(),
            ]);
            $this->audit($actor, 'refund.payout_details_correction_requested', $lockedRefund, [
                'reason' => $reason,
                'account_number_last4' => $detail->account_number_last4,
            ]);

            return $detail->fresh();
        }, 3);
    }

    private function audit(User $actor, string $action, Refund $refund, array $newValues): void
    {
        // Decision Log:
        // Audit only the bank label and last four digits. Full bank credentials are
        // encrypted business data and must never be copied into general audit logs.
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'entity_type' => 'refund',
            'entity_id' => $refund->id,
            'old_values' => [],
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
