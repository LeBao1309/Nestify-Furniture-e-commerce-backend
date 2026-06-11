<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Voucher\StoreVoucherRequest;
use App\Http\Requests\Voucher\UpdateVoucherRequest;
use App\Http\Resources\VoucherResource;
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
        $perPage  = (int) $request->query('per_page', '20');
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
        $voucher = \App\Models\Voucher::findOrFail($id);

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
}
