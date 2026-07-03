<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductVariantResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'name'           => ['nullable', 'string', 'max:255'],
            'price'          => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'attributes'     => ['nullable', 'array'],
            'model_3d_url'   => ['nullable', 'string', 'url', 'max:500'],
        ]);

        // For products WITHOUT variant_options, name must be provided explicitly.
        $product = Product::find($id);
        if ($product && empty($product->variant_options) && empty($data['name'])) {
            throw ValidationException::withMessages([
                'name' => 'Vui lòng nhập tên phiên bản.',
            ]);
        }

        try {
            $variant = $this->service->createVariant($id, $data);

            return response()->json([
                'data' => new ProductVariantResource($variant),
            ], 201);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Backstop cho race: unique(product_id, options_key) đã chặn ở DB.
            throw ValidationException::withMessages([
                'attributes' => 'Tổ hợp thuộc tính này đã có biến thể.',
            ]);
        }
    }

    /**
     * POST /api/admin/products/{id}/variants/bulk — bulk-create missing variant combinations (idempotent).
     */
    public function bulkStore(Request $request, int $productId): JsonResponse
    {
        $data = $request->validate([
            'variants'                  => ['required', 'array', 'min:1'],
            'variants.*.attributes'     => ['required', 'array'],
            'variants.*.price'          => ['required', 'numeric', 'min:0'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0'],
            'variants.*.sku'            => ['nullable', 'string', 'max:100'],
        ]);

        $product = Product::find($productId);
        if (! $product) {
            return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.']], 404);
        }

        foreach ($data['variants'] as $row) {
            $this->service->assertAttributesMatchOptions($row['attributes'], $product->variant_options ?? []);
        }

        $variants = $this->service->bulkCreateVariants($productId, $data['variants']);

        return response()->json(['data' => ProductVariantResource::collection($variants)], 201);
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
