<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Voucher\GrantVoucherRequest;
use App\Http\Requests\Voucher\StoreVoucherRequest;
use App\Http\Requests\Voucher\UpdateVoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\User;
use App\Models\Voucher;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VoucherController extends Controller
{
    public function __construct(
        private readonly VoucherService $voucherService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->query('per_page', '20');
        $vouchers = $this->voucherService->index($perPage);

        return VoucherResource::collection($vouchers);
    }

    public function store(StoreVoucherRequest $request): JsonResponse
    {
        $voucher = $this->voucherService->create($request->validated());

        return response()->json(['data' => new VoucherResource($voucher)], 201);
    }

    public function show(int $id): JsonResponse
    {
        $voucher = Voucher::findOrFail($id);

        return response()->json(['data' => new VoucherResource($voucher)]);
    }

    public function update(UpdateVoucherRequest $request, int $id): JsonResponse
    {
        $voucher = $this->voucherService->update($id, $request->validated());

        return response()->json(['data' => new VoucherResource($voucher)]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->voucherService->destroy($id);

        return response()->json(null, 204);
    }

    public function assignable(): JsonResponse
    {
        return response()->json(['data' => VoucherResource::collection($this->voucherService->assignable())]);
    }

    public function grant(GrantVoucherRequest $request, Voucher $voucher): JsonResponse
    {
        $result = $this->voucherService->grant($voucher, User::findOrFail((int) $request->validated('user_id')));

        return response()->json(['data' => [
            'voucher' => new VoucherResource($voucher),
            'granted_at' => $result['grant']->granted_at?->toIso8601String(),
        ], 'meta' => ['already_granted' => $result['already_granted']]]);
    }
}
