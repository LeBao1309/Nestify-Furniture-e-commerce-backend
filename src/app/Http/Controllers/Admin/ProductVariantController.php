<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductVariantResource;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductVariantController extends Controller
{
    public function __construct(private readonly ProductService $service) {}

    /**
     * POST /api/admin/products/{id}/variants — create a variant.
     */
    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'sku'            => ['nullable', 'string', 'max:100', 'unique:product_variants,sku'],
            'name'           => ['required', 'string', 'max:255'],
            'price'          => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'attributes'     => ['nullable', 'array'],
            'model_3d_url'   => ['nullable', 'string', 'url', 'max:500'],
        ]);

        try {
            $variant = $this->service->createVariant($id, $data);

            return response()->json([
                'data' => new ProductVariantResource($variant),
            ], 201);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }

    /**
     * PATCH /api/admin/variants/{id} — update a variant.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name'           => ['sometimes', 'string', 'max:255'],
            'price'          => ['sometimes', 'numeric', 'min:0'],
            'stock_quantity' => ['sometimes', 'integer', 'min:0'],
            'attributes'     => ['nullable', 'array'],
            'model_3d_url'   => ['nullable', 'string', 'url', 'max:500'],
            'is_active'      => ['sometimes', 'boolean'],
        ]);

        try {
            $variant = $this->service->updateVariant($id, $data);

            return response()->json([
                'data' => new ProductVariantResource($variant),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Biến thể không tồn tại.'],
            ], 404);
        }
    }
}
