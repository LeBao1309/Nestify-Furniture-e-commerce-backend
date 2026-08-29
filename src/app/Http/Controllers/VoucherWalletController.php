<?php

namespace App\Http\Controllers;

use App\Http\Resources\VoucherResource;
use App\Models\UserVoucher;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
            ->with('voucher')->latest('granted_at')->get()
            ->map(fn (UserVoucher $claim) => [
                'granted_at' => ($claim->granted_at ?? $claim->claimed_at)->toIso8601String(),
                'source' => $claim->source ?? 'legacy_claim',
                'voucher' => new VoucherResource($claim->voucher),
            ]);

        return response()->json(['data' => $claims]);
    }
}
