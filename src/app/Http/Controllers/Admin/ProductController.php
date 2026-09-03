<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\CreateProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\AdminProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $service) {}

    /**
     * GET /api/admin/products — admin product list with offset pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['search'] ?? '');

        $products = Product::with(['category', 'variants'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->whereLike('name', "%{$search}%")
                    ->orWhereLike('slug', "%{$search}%");
            }))
            ->latest()
            ->paginate(20);

        return response()->json([
            'data' => AdminProductResource::collection($products->items()),
            'meta' => [
                'total' => $products->total(),
                'last_page' => $products->lastPage(),
                'page' => $products->currentPage(),
            ],
        ]);
    }

    /**
     * GET /api/admin/products/{product} — single product with relations.
     *
     * Backs the admin edit page on deep-link / refresh (when the list-passed
     * router state is absent). Implicit binding → 404 if the id doesn't exist.
     * Eager-loads seoDraft to provide pending_draft_score for sync UI feedback.
     */
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'data' => new AdminProductResource($product->load(['category', 'variants', 'media', 'seoDraft'])),
        ]);
    }

    /**
     * POST /api/admin/products — create a new product.
     */
    public function store(CreateProductRequest $request): JsonResponse
    {
        $product = $this->service->create($request->validated());

        return response()->json([
            'data' => new AdminProductResource($product),
        ], 201);
    }

    /**
     * PATCH /api/admin/products/{id} — update a product.
     */
    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        try {
            $product = $this->service->update($id, $request->validated());

            return response()->json([
                'data' => new AdminProductResource($product),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }

    /**
     * DELETE /api/admin/products/{id} — soft-delete a product.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $this->service->delete($id);

            return response()->json(null, 204);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }
}
