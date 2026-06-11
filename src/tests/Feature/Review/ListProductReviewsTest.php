<?php

declare(strict_types=1);

namespace Tests\Feature\Review;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListProductReviewsTest extends TestCase
{
    use RefreshDatabase;

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_guest_can_list_approved_reviews_for_product(): void
    {
        $product = Product::factory()->create();
        Review::factory()->approved()->create(['product_id' => $product->id]);

        $this->getJson("/api/products/{$product->slug}/reviews")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'approved');
    }

    public function test_list_only_returns_approved_reviews(): void
    {
        $product = Product::factory()->create();
        Review::factory()->approved()->create(['product_id' => $product->id]);
        Review::factory()->create(['product_id' => $product->id]); // pending
        Review::factory()->rejected()->create(['product_id' => $product->id]);

        $this->getJson("/api/products/{$product->slug}/reviews")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'approved');
    }

    public function test_list_returns_empty_when_no_reviews(): void
    {
        $product = Product::factory()->create();

        $this->getJson("/api/products/{$product->slug}/reviews")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    // ── Not found ─────────────────────────────────────────────────────────────

    public function test_list_returns_not_found_for_nonexistent_product(): void
    {
        $this->getJson('/api/products/non-existent-slug/reviews')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // ── Pagination ────────────────────────────────────────────────────────────

    public function test_list_respects_limit_and_returns_pagination_meta(): void
    {
        $product = Product::factory()->create();
        Review::factory()->approved()->count(3)->create(['product_id' => $product->id]);

        $response = $this->getJson("/api/products/{$product->slug}/reviews?limit=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.limit', 2)
            ->assertJsonPath('meta.pagination.has_more', true);

        $this->assertNotNull($response->json('meta.pagination.next_cursor'));
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_list_returns_correct_response_structure(): void
    {
        $product = Product::factory()->create();
        Review::factory()->approved()->create(['product_id' => $product->id]);

        $this->getJson("/api/products/{$product->slug}/reviews")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    ['id', 'rating', 'title', 'body', 'status', 'user' => ['id', 'name'], 'comments', 'created_at', 'updated_at'],
                ],
                'meta' => ['pagination' => ['next_cursor', 'has_more', 'limit']],
            ]);
    }
}
