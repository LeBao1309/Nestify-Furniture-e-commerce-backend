<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Voucher;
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
}
