<?php

namespace App\Http\Controllers;

use App\DTOs\ProductFilterDTO;
use App\Http\Resources\ProductResource;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $service) {}

    /**
     * GET /api/products — public product listing with cursor pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $dto  = ProductFilterDTO::fromRequest($request);
        $page = $this->service->list($dto);

        return response()->json([
            'data' => ProductResource::collection($page->items()),
            'meta' => [
                'pagination' => [
                    'next_cursor' => $page->nextCursor()?->encode(),
                    'has_more'    => $page->hasMorePages(),
                    'limit'       => $dto->limit,
                ],
            ],
        ]);
    }

    /**
     * GET /api/products/best-sellers — products ranked by units sold (order data).
     */
    public function bestSellers(Request $request): JsonResponse
    {
        $limit    = min(max((int) $request->input('limit', 8), 1), 24);
        $products = $this->service->bestSellers($limit);

        return response()->json([
            'data' => ProductResource::collection($products),
        ]);
    }

    /** GET /api/products/featured — staff-curated active products. */
    public function featured(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->input('limit', 8), 1), 24);

        return response()->json([
            'data' => ProductResource::collection($this->service->featured($limit)),
        ]);
    }

    /**
     * GET /api/products/{slug} — public product detail.
     */
    public function show(string $slug): JsonResponse
    {
        try {
            $product = $this->service->findBySlug($slug);

            return response()->json([
                'data' => new ProductResource($product),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }
}
