<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Events\ReviewSubmitted;
use App\Exceptions\DuplicateReviewException;
use App\Exceptions\NotVerifiedPurchaseException;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Notifications\ReviewApprovedNotification;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Log;

class ReviewService
{
    /**
     * List approved reviews for a product (public), cursor-paginated.
     */
    public function listForProduct(int $productId, int $limit = 20): CursorPaginator
    {
        Log::info('ReviewService: listing reviews for product', ['product_id' => $productId]);

        return Review::where('product_id', $productId)
            ->approved()
            ->with(['user', 'comments.user'])
            ->orderByDesc('created_at')
            ->cursorPaginate($limit);
    }

    /**
     * Create a review for a product (authenticated user).
     *
     * Enforces:
     * - One review per user per product (DB unique constraint)
     * - User must have a delivered order containing this product
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     * @throws DuplicateReviewException
     * @throws NotVerifiedPurchaseException
     */
    public function create(int $productId, int $userId, array $data): Review
    {
        Log::info('ReviewService: creating review', [
            'product_id' => $productId,
            'user_id'    => $userId,
        ]);

        // Verify product exists
        Product::findOrFail($productId);

        // Check for duplicate review (unique constraint will also catch this)
        $existing = Review::where('product_id', $productId)
            ->where('user_id', $userId)
            ->exists();

        if ($existing) {
            Log::warning('ReviewService: duplicate review attempt', [
                'product_id' => $productId,
                'user_id'    => $userId,
            ]);
            throw new DuplicateReviewException();
        }

        // Verify the order belongs to this user, was delivered, and contains this product
        $hasVerifiedPurchase = Order::where('id', $data['order_id'])
            ->where('user_id', $userId)
            ->where('status', OrderStatus::Delivered)
            ->whereHas('items', fn ($q) => $q->whereHas('variant', fn ($q2) => $q2->where('product_id', $productId)))
            ->exists();

        if (! $hasVerifiedPurchase) {
            Log::warning('ReviewService: review attempt without verified purchase', [
                'product_id' => $productId,
                'user_id'    => $userId,
                'order_id'   => $data['order_id'],
            ]);
            throw new NotVerifiedPurchaseException();
        }

        $review = Review::create([
            'product_id' => $productId,
            'user_id'    => $userId,
            'order_id'   => $data['order_id'],
            'rating'     => $data['rating'],
            'title'      => $data['title'] ?? null,
            'body'       => $data['body'],
            'status'     => ReviewStatus::Pending,
        ]);

        Log::info('ReviewService: review created (pending moderation)', ['review_id' => $review->id]);

        event(new ReviewSubmitted($review));

        return $review->load('user');
    }

    /**
     * List all pending reviews (admin moderation queue), cursor-paginated.
     */
    public function listPending(int $limit = 20): CursorPaginator
    {
        Log::info('ReviewService: fetching pending reviews for moderation');

        return Review::where('status', ReviewStatus::Pending)
            ->with(['user', 'product'])
            ->orderBy('created_at')
            ->cursorPaginate($limit);
    }

    /**
     * Approve a review (admin).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function approve(int $id): Review
    {
        $review = Review::findOrFail($id);

        if ($review->status === ReviewStatus::Approved) {
            Log::info('ReviewService: review already approved', ['id' => $id]);
            return $review;
        }

        $review->update(['status' => ReviewStatus::Approved]);
        Log::info('ReviewService: review approved', ['id' => $id]);

        $review = $review->fresh()->load(['user', 'product']);
        $review->user->notify(new ReviewApprovedNotification($review));

        return $review;
    }

    /**
     * Reject a review (admin).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function reject(int $id): Review
    {
        $review = Review::findOrFail($id);

        if ($review->status === ReviewStatus::Rejected) {
            Log::info('ReviewService: review already rejected', ['id' => $id]);
            return $review;
        }

        $review->update(['status' => ReviewStatus::Rejected]);
        Log::warning('ReviewService: review rejected', ['id' => $id]);

        return $review->fresh()->load('user');
    }
}
