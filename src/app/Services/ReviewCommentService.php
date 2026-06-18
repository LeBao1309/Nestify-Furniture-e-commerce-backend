<?php

namespace App\Services;

use App\Models\Review;
use App\Models\ReviewComment;
use Illuminate\Support\Facades\Log;

class ReviewCommentService
{
    /**
     * Add a comment to a review.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function create(int $reviewId, int $userId, array $data): ReviewComment
    {
        Log::info('ReviewCommentService: creating comment', [
            'review_id' => $reviewId,
            'user_id'   => $userId,
        ]);

        // Only approved (publicly visible) reviews accept comments. A non-approved
        // review is treated as not found (ModelNotFoundException → 404), avoiding
        // both commenting on hidden reviews and leaking their existence.
        $review = Review::approved()->findOrFail($reviewId);

        $comment = ReviewComment::create([
            'review_id' => $review->id,
            'user_id'   => $userId,
            'body'      => $data['body'],
        ]);

        Log::info('ReviewCommentService: comment created', ['comment_id' => $comment->id]);

        return $comment->load('user');
    }
}
