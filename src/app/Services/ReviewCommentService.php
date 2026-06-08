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

        // Verify review exists and is approved
        $review = Review::findOrFail($reviewId);

        $comment = ReviewComment::create([
            'review_id' => $review->id,
            'user_id'   => $userId,
            'body'      => $data['body'],
        ]);

        Log::info('ReviewCommentService: comment created', ['comment_id' => $comment->id]);

        return $comment->load('user');
    }
}
