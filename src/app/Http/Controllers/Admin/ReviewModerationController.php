<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewModerationController extends Controller
{
    public function __construct(private readonly ReviewService $service) {}

    /**
     * GET /api/admin/reviews — list pending reviews for moderation.
     */
    public function index(Request $request): JsonResponse
    {
        $limit = min((int) $request->input('limit', 20), 100);
        $page  = $this->service->listPending($limit);

        return response()->json([
            'data' => ReviewResource::collection($page->items()),
            'meta' => [
                'pagination' => [
                    'next_cursor' => $page->nextCursor()?->encode(),
                    'has_more'    => $page->hasMorePages(),
                    'limit'       => $limit,
                ],
            ],
        ]);
    }

    /**
     * PATCH /api/admin/reviews/{id}/approve — approve a review.
     */
    public function approve(int $id): JsonResponse
    {
        try {
            $review = $this->service->approve($id);

            return response()->json([
                'data' => new ReviewResource($review),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Đánh giá không tồn tại.'],
            ], 404);
        }
    }

    /**
     * PATCH /api/admin/reviews/{id}/reject — reject a review.
     */
    public function reject(int $id): JsonResponse
    {
        try {
            $review = $this->service->reject($id);

            return response()->json([
                'data' => new ReviewResource($review),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Đánh giá không tồn tại.'],
            ], 404);
        }
    }
}
