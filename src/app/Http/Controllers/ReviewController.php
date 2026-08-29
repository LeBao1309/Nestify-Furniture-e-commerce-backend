<?php

namespace App\Http\Controllers;

use App\Http\Requests\Review\StoreReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Product;
use App\Services\ReviewService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $service) {}

    /**
     * GET /api/products/{slug}/reviews — public approved reviews for a product.
     */
    public function index(Request $request, string $slug): JsonResponse
    {
        try {
            $product = Product::where('slug', $slug)->firstOrFail();
            $limit = min((int) $request->input('limit', 20), 100);
            $page = $this->service->listForProduct($product->id, $limit);

            return response()->json([
                'data' => ReviewResource::collection($page->items()),
                'meta' => [
                    'pagination' => [
                        'next_cursor' => $page->nextCursor()?->encode(),
                        'has_more' => $page->hasMorePages(),
                        'limit' => $limit,
                    ],
                ],
            ]);
        } catch (ModelNotFoundException) {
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
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }

    public function eligibility(Request $request, int $id): JsonResponse
    {
        try {
            $eligibility = $this->service->eligibility($id, $request->user()->id);

            return response()->json(['data' => [
                'can_review' => $eligibility['can_review'],
                'reason' => $eligibility['reason'],
                'order_id' => $eligibility['order_id'],
                'review' => $eligibility['review'] ? new ReviewResource($eligibility['review']) : null,
            ]]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }
}
