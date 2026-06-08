<?php

namespace App\Http\Controllers;

use App\Http\Requests\Review\StoreReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Product;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $service) {}

    /**
     * GET /api/products/{slug}/reviews — public approved reviews for a product.
     */
    public function index(string $slug): JsonResponse
    {
        try {
            $product = Product::where('slug', $slug)->firstOrFail();
            $reviews = $this->service->listForProduct($product->id);

            return response()->json([
                'data' => ReviewResource::collection($reviews),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }

    /**
     * POST /api/products/{id}/reviews — create a review (authenticated).
     */
    public function store(StoreReviewRequest $request, int $id): JsonResponse
    {
        try {
            $review = $this->service->create(
                $id,
                $request->user()->id,
                $request->validated(),
            );

            return response()->json([
                'data' => new ReviewResource($review),
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => ['code' => 'DUPLICATE_REVIEW', 'message' => $e->getMessage()],
            ], 409);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }
}
