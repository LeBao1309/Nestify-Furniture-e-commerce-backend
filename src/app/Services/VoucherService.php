<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;
use App\Notifications\VoucherGrantedNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class VoucherService
{
    public function index(int $perPage = 20): LengthAwarePaginator
    {
        return Voucher::orderByDesc('created_at')->paginate($perPage);
    }

    public function create(array $data): Voucher
    {
        Log::info('[Voucher] create', ['code' => $data['code'] ?? null]);

        return Voucher::create($data);
    }

    public function update(int $id, array $data): Voucher
    {
        $voucher = Voucher::findOrFail($id);

        Log::info('[Voucher] update', ['id' => $id]);

        $voucher->update($data);

        return $voucher->fresh();
    }

    public function destroy(int $id): void
    {
        $voucher = Voucher::findOrFail($id);

        Log::info('[Voucher] destroy', ['id' => $id]);

        $voucher->delete();
    }

    public function assignable(): array
    {
        return Voucher::query()->active()->where('is_public', false)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('code')->get()->all();
    }

    /** @return array{grant: UserVoucher, already_granted: bool} */
    public function grant(Voucher $voucher, User $user): array
    {
        abort_if($voucher->is_public, 422, 'Voucher công khai không cần cấp riêng.');
        abort_if($voucher->status !== 'active', 422, 'Chỉ có thể tặng voucher đang hoạt động.');
        abort_if($user->isStaff(), 422, 'Chỉ có thể tặng voucher mua hàng cho khách hàng.');

        $grant = UserVoucher::query()->where('user_id', $user->id)
            ->where('voucher_id', $voucher->id)->first();
        if ($grant) {
            return ['grant' => $grant, 'already_granted' => true];
        }

        $grant = UserVoucher::create([
            'user_id' => $user->id,
            'voucher_id' => $voucher->id,
            'claimed_at' => now(), // legacy runtime column; logical ERD uses granted_at.
            'granted_at' => now(),
            'source' => 'admin',
        ]);
        $user->notify(new VoucherGrantedNotification($voucher));

        return ['grant' => $grant, 'already_granted' => false];
    }
}
