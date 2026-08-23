<?php

namespace App\Http\Controllers;

use App\Http\Resources\VoucherResource;
use App\Models\UserVoucher;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VoucherWalletController extends Controller
{
    public function campaigns(): JsonResponse
    {
        $vouchers = Voucher::query()->active()->where('is_public', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereColumn('current_usage', '<', 'max_usage_total')
            ->orderBy('expires_at')->get();

        return response()->json(['data' => VoucherResource::collection($vouchers)]);
    }

    public function wallet(Request $request): JsonResponse
    {
        $claims = UserVoucher::query()->where('user_id', $request->user()->id)
            ->with('voucher')->latest('claimed_at')->get()
            ->map(fn (UserVoucher $claim) => [
                'claimed_at' => $claim->claimed_at->toIso8601String(),
                'voucher' => new VoucherResource($claim->voucher),
            ]);

        return response()->json(['data' => $claims]);
    }

    public function claim(Request $request, Voucher $voucher): JsonResponse
    {
        abort_if($request->user()->isStaff(), 403, 'Tài khoản nhân viên không thể nhận voucher mua hàng.');

        $claim = DB::transaction(function () use ($request, $voucher) {
            $locked = Voucher::query()->whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'active' && $locked->is_public && $locked->claim_required, 409, 'Voucher này không mở để thu thập.');
            abort_if($locked->starts_at?->isFuture() || $locked->expires_at?->isPast(), 409, 'Voucher không nằm trong thời gian thu thập.');

            $existing = UserVoucher::query()->where('user_id', $request->user()->id)
                ->where('voucher_id', $locked->id)->first();
            if ($existing) {
                return $existing;
            }

            abort_if($locked->claims()->count() >= $locked->max_usage_total, 409, 'Voucher đã được nhận hết.');

            return UserVoucher::create([
                'user_id' => $request->user()->id,
                'voucher_id' => $locked->id,
                'claimed_at' => now(),
            ]);
        });

        return response()->json(['data' => [
            'claimed_at' => $claim->claimed_at->toIso8601String(),
            'voucher' => new VoucherResource($voucher->fresh()),
        ]]);
    }
}
