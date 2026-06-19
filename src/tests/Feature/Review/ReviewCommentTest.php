<?php

declare(strict_types=1);

namespace Tests\Feature\Review;

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewCommentTest extends TestCase
{
    use RefreshDatabase;

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_user_can_comment_on_review(): void
    {
        $user   = User::factory()->verified()->create();
        $review = Review::factory()->approved()->create();

        $this->actingAs($user)
            ->postJson("/api/reviews/{$review->id}/comments", [
                'body' => 'Cảm ơn bạn đã chia sẻ.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Cảm ơn bạn đã chia sẻ.')
            ->assertJsonPath('data.user.id', $user->id);

        $this->assertDatabaseHas('review_comments', [
            'review_id' => $review->id,
            'user_id'   => $user->id,
            'body'      => 'Cảm ơn bạn đã chia sẻ.',
        ]);
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_comment_on_review(): void
    {
        $review = Review::factory()->approved()->create();

        $this->postJson("/api/reviews/{$review->id}/comments", ['body' => 'Test comment'])
            ->assertUnauthorized();
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_comment_fails_without_body(): void
    {
        $user   = User::factory()->verified()->create();
        $review = Review::factory()->approved()->create();

        $this->actingAs($user)
            ->postJson("/api/reviews/{$review->id}/comments", [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    // ── Not found ─────────────────────────────────────────────────────────────

    public function test_comment_fails_for_nonexistent_review(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/reviews/999999/comments', ['body' => 'Test comment'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_comment_returns_correct_response_structure(): void
    {
        $user   = User::factory()->verified()->create();
        $review = Review::factory()->approved()->create();

        $this->actingAs($user)
            ->postJson("/api/reviews/{$review->id}/comments", ['body' => 'Sản phẩm dùng tốt'])
            ->assertCreated()
            ->assertJsonStructure([
                'data' => ['id', 'body', 'user' => ['id', 'name'], 'created_at'],
            ]);
    }

    // ── Business rule ──────────────────────────────────────────────────────────

    public function test_cannot_comment_on_a_non_approved_review(): void
    {
        $user   = User::factory()->verified()->create();
        $review = Review::factory()->create(['status' => \App\Enums\ReviewStatus::Pending]);

        $this->actingAs($user)
            ->postJson("/api/reviews/{$review->id}/comments", ['body' => 'Bình luận lên review chưa duyệt'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->assertDatabaseCount('review_comments', 0);
    }
}
