<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\ReviewStatus;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ReviewApprovedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReviewModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = User::factory()->create();
        $this->customer = User::factory()->create();

        Gate::define('moderate_reviews', fn (User $u) => $u->id === $this->admin->id);
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_admin_can_list_pending_reviews(): void
    {
        Review::factory()->count(2)->create(['status' => ReviewStatus::Pending]);
        Review::factory()->approved()->create();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/reviews')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'rating', 'status', 'user', 'created_at']],
                'meta' => ['pagination' => ['next_cursor', 'has_more', 'limit']],
            ]);
    }

    public function test_admin_can_approve_review(): void
    {
        Notification::fake();

        $review = Review::factory()->create(['status' => ReviewStatus::Pending]);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/reviews/{$review->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'status' => 'approved']);

        Notification::assertSentTo($review->user, ReviewApprovedNotification::class);
    }

    public function test_admin_can_reject_review(): void
    {
        $review = Review::factory()->create(['status' => ReviewStatus::Pending]);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/reviews/{$review->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'status' => 'rejected']);
    }

    public function test_approved_review_appears_in_public_list_and_rejected_does_not(): void
    {
        Notification::fake();

        $approved = Review::factory()->create(['status' => ReviewStatus::Pending]);
        $rejected = Review::factory()->create([
            'status'     => ReviewStatus::Pending,
            'product_id' => $approved->product_id,
        ]);

        $this->actingAs($this->admin)->patchJson("/api/admin/reviews/{$approved->id}/approve")->assertOk();
        $this->actingAs($this->admin)->patchJson("/api/admin/reviews/{$rejected->id}/reject")->assertOk();

        $this->getJson("/api/products/{$approved->product->slug}/reviews")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id);
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_list_pending_reviews(): void
    {
        $this->getJson('/api/admin/reviews')->assertUnauthorized();
    }

    public function test_guest_cannot_approve_review(): void
    {
        $review = Review::factory()->create(['status' => ReviewStatus::Pending]);

        $this->patchJson("/api/admin/reviews/{$review->id}/approve")->assertUnauthorized();
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_customer_without_permission_cannot_list_pending_reviews(): void
    {
        $this->actingAs($this->customer)
            ->getJson('/api/admin/reviews')
            ->assertForbidden();
    }

    public function test_customer_without_permission_cannot_approve_review(): void
    {
        $review = Review::factory()->create(['status' => ReviewStatus::Pending]);

        $this->actingAs($this->customer)
            ->patchJson("/api/admin/reviews/{$review->id}/approve")
            ->assertForbidden();
    }

    // ── Not found ─────────────────────────────────────────────────────────────

    public function test_approve_review_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/admin/reviews/999999/approve')
            ->assertNotFound();
    }

    public function test_reject_review_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/admin/reviews/999999/reject')
            ->assertNotFound();
    }
}
