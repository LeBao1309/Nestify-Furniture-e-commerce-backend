<?php

declare(strict_types=1);

namespace Tests\Feature\Review;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreReviewTest extends TestCase
{
    use RefreshDatabase;

    private function createDeliveredOrder(User $user, Product $product): Order
    {
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $order = Order::factory()->delivered()->create(['user_id' => $user->id]);

        OrderItem::factory()->create(['order_id' => $order->id, 'variant_id' => $variant->id]);

        return $order;
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_clean_verified_review_is_published_immediately_with_structured_evidence(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = $this->createDeliveredOrder($user, $product);

        $this->actingAs($user)
            ->postJson("/api/products/{$product->id}/reviews", [
                'order_id' => $order->id,
                'rating' => 5,
                'title' => 'Tuyệt vời',
                'body' => 'Sản phẩm rất tốt, đóng gói cẩn thận.',
                'color_accuracy' => 'accurate',
                'size_fit' => 'as_expected',
                'material_quality' => 5,
                'delivery_experience' => 4,
                'usage_duration' => 'one_to_six_months',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.verified_purchase', true)
            ->assertJsonPath('data.evidence.color_accuracy', 'accurate');

        $this->assertDatabaseHas('reviews', [
            'product_id' => $product->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
            'rating' => 5,
            'status' => 'approved',
        ]);
    }

    public function test_review_with_contact_or_link_signal_is_held_for_moderation(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = $this->createDeliveredOrder($user, $product);

        $this->actingAs($user)
            ->postJson("/api/products/{$product->id}/reviews", [
                'order_id' => $order->id,
                'rating' => 4,
                'body' => 'Xem ảnh thêm tại https://example.com và gọi 0901234567.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $review = Review::where('product_id', $product->id)->firstOrFail();
        $this->assertContains('external_link', $review->moderation_flags);
        $this->assertContains('contact_information', $review->moderation_flags);
    }

    public function test_structured_evidence_rejects_unknown_values(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = $this->createDeliveredOrder($user, $product);

        $this->actingAs($user)
            ->postJson("/api/products/{$product->id}/reviews", [
                'order_id' => $order->id,
                'rating' => 5,
                'body' => 'Nội dung hợp lệ.',
                'color_accuracy' => 'perfect_marketing_claim',
                'material_quality' => 8,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_create_review(): void
    {
        $product = Product::factory()->create();

        $this->postJson("/api/products/{$product->id}/reviews", [
            'order_id' => 1,
            'rating' => 5,
            'body' => 'Test review',
        ])->assertUnauthorized();
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_create_review_fails_without_required_fields(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();

        $this->actingAs($user)
            ->postJson("/api/products/{$product->id}/reviews", [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    // ── Business rules ────────────────────────────────────────────────────────

    public function test_review_eligibility_returns_the_delivered_order_to_use(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = $this->createDeliveredOrder($user, $product);

        $this->actingAs($user)
            ->getJson("/api/products/{$product->id}/review-eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', true)
            ->assertJsonPath('data.reason', null)
            ->assertJsonPath('data.order_id', $order->id)
            ->assertJsonPath('data.review', null);
    }

    public function test_review_eligibility_exposes_an_existing_review_before_the_form_is_shown(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = $this->createDeliveredOrder($user, $product);
        $review = Review::factory()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
            'status' => 'approved',
        ]);

        $this->actingAs($user)
            ->getJson("/api/products/{$product->id}/review-eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.reason', 'already_reviewed')
            ->assertJsonPath('data.order_id', null)
            ->assertJsonPath('data.review.id', $review->id)
            ->assertJsonPath('data.review.status', 'approved');
    }

    public function test_review_eligibility_is_closed_without_a_delivered_purchase(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();

        $this->actingAs($user)
            ->getJson("/api/products/{$product->id}/review-eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.reason', 'not_delivered')
            ->assertJsonPath('data.review', null);
    }

    public function test_create_review_fails_without_verified_purchase(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]); // pending_payment, no items

        $this->actingAs($user)
            ->postJson("/api/products/{$product->id}/reviews", [
                'order_id' => $order->id,
                'rating' => 4,
                'body' => 'Chưa nhận hàng nhưng vẫn đánh giá',
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseMissing('reviews', [
            'product_id' => $product->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_create_review_fails_with_duplicate(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = $this->createDeliveredOrder($user, $product);

        Review::factory()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson("/api/products/{$product->id}/reviews", [
                'order_id' => $order->id,
                'rating' => 3,
                'body' => 'Đánh giá lần thứ hai',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'DUPLICATE_REVIEW');
    }

    // ── Not found ─────────────────────────────────────────────────────────────

    public function test_create_review_fails_for_nonexistent_product(): void
    {
        $user = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/products/999999/reviews', [
                'order_id' => $order->id,
                'rating' => 4,
                'body' => 'Test review',
            ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_create_review_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $order = $this->createDeliveredOrder($user, $product);

        $response = $this->actingAs($user)
            ->postJson("/api/products/{$product->id}/reviews", [
                'order_id' => $order->id,
                'rating' => 5,
                'title' => 'Good',
                'body' => 'Body content here.',
            ])
            ->assertCreated()
            ->assertJsonStructure([
                'data' => ['id', 'rating', 'title', 'body', 'status', 'user' => ['id', 'name'], 'created_at', 'updated_at'],
            ]);

        $response->assertJsonMissingPath('data.user.password');
    }
}
