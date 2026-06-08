<?php

namespace App\Http\Controllers;

use App\Http\Requests\Review\StoreReviewCommentRequest;
use App\Http\Resources\ReviewCommentResource;
use App\Services\ReviewCommentService;
use Illuminate\Http\JsonResponse;

class ReviewCommentController extends Controller
{
    public function __construct(private readonly ReviewCommentService $service) {}

    /**
     * POST /api/reviews/{id}/comments — add a comment to a review (authenticated).
     */
    public function store(StoreReviewCommentRequest $request, int $id): JsonResponse
    {
        try {
            $comment = $this->service->create(
                $id,
                $request->user()->id,
                $request->validated(),
            );

            return response()->json([
                'data' => new ReviewCommentResource($comment),
            ], 201);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Đánh giá không tồn tại.'],
            ], 404);
        }
    }
}
