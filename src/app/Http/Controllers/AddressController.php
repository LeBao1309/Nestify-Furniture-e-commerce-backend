<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Address\StoreAddressRequest;
use App\Http\Requests\Address\UpdateAddressRequest;
use App\Http\Resources\AddressResource;
use App\Services\AddressService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function __construct(private readonly AddressService $service) {}

    public function index(Request $request): JsonResponse
    {
        $addresses = $this->service->list($request->user());

        return response()->json(['data' => AddressResource::collection($addresses)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $address = $this->service->store($request->user(), $request->validated());

        return response()->json(['data' => new AddressResource($address)], 201, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

    public function update(UpdateAddressRequest $request, int $id): JsonResponse
    {
        try {
            $address = $request->user()->addresses()->findOrFail($id);
            $address = $this->service->update($address, $request->validated());

            return response()->json(['data' => new AddressResource($address)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Địa chỉ không tồn tại.'],
            ], 404);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $address = $request->user()->addresses()->findOrFail($id);
            $this->service->delete($address);

            return response()->json(null, 204);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Địa chỉ không tồn tại.'],
            ], 404);
        }
    }

    public function setDefault(Request $request, int $id): JsonResponse
    {
        try {
            $address = $this->service->setDefault($request->user(), $id);

            return response()->json(['data' => new AddressResource($address)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Địa chỉ không tồn tại.'],
            ], 404);
        }
    }
}
