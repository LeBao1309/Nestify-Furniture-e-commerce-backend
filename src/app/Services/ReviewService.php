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
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
            ->with('user')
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
     * @throws ModelNotFoundException
     * @throws DuplicateReviewException
     * @throws NotVerifiedPurchaseException
     */
    public function create(int $productId, int $userId, array $data): Review
    {
        Log::info('ReviewService: creating review', [
            'product_id' => $productId,
            'user_id' => $userId,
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
                'user_id' => $userId,
            ]);
            throw new DuplicateReviewException;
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
                'user_id' => $userId,
                'order_id' => $data['order_id'],
            ]);
            throw new NotVerifiedPurchaseException;
        }

        $moderationFlags = $this->moderationFlags(($data['title'] ?? '').' '.$data['body']);
        $status = $moderationFlags === [] ? ReviewStatus::Approved : ReviewStatus::Pending;

        $review = Review::create([
            'product_id' => $productId,
            'user_id' => $userId,
            'order_id' => $data['order_id'],
            'rating' => $data['rating'],
            'title' => $data['title'] ?? null,
            'body' => $data['body'],
            'status' => $status,
            'color_accuracy' => $data['color_accuracy'] ?? null,
            'size_fit' => $data['size_fit'] ?? null,
            'material_quality' => $data['material_quality'] ?? null,
            'delivery_experience' => $data['delivery_experience'] ?? null,
            'usage_duration' => $data['usage_duration'] ?? null,
            'moderation_flags' => $moderationFlags ?: null,
        ]);

        Log::info('ReviewService: review created', ['review_id' => $review->id, 'status' => $status->value]);

        if ($status === ReviewStatus::Pending) {
            event(new ReviewSubmitted($review));
        }

        return $review->load(['user', 'product', 'order.items.variant']);
    }

    /** Return the authoritative form state for one user/product pair. */
    public function eligibility(int $productId, int $userId): array
    {
        Product::findOrFail($productId);

        $review = Review::query()
            ->where('product_id', $productId)
            ->where('user_id', $userId)
            ->first();

        if ($review) {
            return [
                'can_review' => false,
                'reason' => 'already_reviewed',
                'order_id' => null,
                'review' => $review,
            ];
        }

        $orderId = Order::query()
            ->where('user_id', $userId)
            ->where('status', OrderStatus::Delivered)
            ->whereHas('items', fn ($query) => $query->whereHas(
                'variant',
                fn ($variantQuery) => $variantQuery->where('product_id', $productId),
            ))
            ->latest('id')
            ->value('id');

        return [
            'can_review' => $orderId !== null,
            'reason' => $orderId === null ? 'not_delivered' : null,
            'order_id' => $orderId,
            'review' => null,
        ];
    }

    /**
     * List all pending reviews (admin moderation queue), cursor-paginated.
     */
    public function listPending(int $limit = 20): CursorPaginator
    {
        Log::info('ReviewService: fetching pending reviews for moderation');

        return Review::where('status', ReviewStatus::Pending)
            ->with(['user', 'product', 'order.items.variant'])
            ->orderBy('created_at')
            ->cursorPaginate($limit);
    }

    /**
     * Approve a review (admin).
     *
     * @throws ModelNotFoundException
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
     * @throws ModelNotFoundException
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

    /** Deterministic high-confidence signals only; low ratings are never a risk flag. */
    private function moderationFlags(string $content): array
    {
        $flags = [];

        if (preg_match('~(?:https?://|www\.)~iu', $content)) {
            $flags[] = 'external_link';
        }

        if (
            preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu', $content)
            || preg_match('/(?<!\d)(?:\+?84|0)\d{8,10}(?!\d)/u', preg_replace('/[\s.-]+/', '', $content))
        ) {
            $flags[] = 'contact_information';
        }

        return $flags;
    }
}
