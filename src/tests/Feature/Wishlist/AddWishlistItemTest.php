<?php

declare(strict_types=1);

namespace Tests\Feature\Wishlist;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddWishlistItemTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_add_item(): void
    {
        $this->postJson('/api/wishlist/items', ['variant_id' => 1])
            ->assertUnauthorized();
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_unverified_user_cannot_add_item(): void
    {
        $user = User::factory()->unverified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $variant->id])
            ->assertForbidden();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_add_item_to_wishlist(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $variant->id])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'variant', 'notify_on_restock', 'added_at']])
            ->assertJsonPath('data.notify_on_restock', true);

        $this->assertDatabaseHas('wishlist_items', [
            'variant_id' => $variant->id,
            'notify_on_restock' => true,
        ]);
    }

    public function test_user_can_add_item_with_notify_on_restock_disabled(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', [
                'variant_id' => $variant->id,
                'notify_on_restock' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.notify_on_restock', false);

        $this->assertDatabaseHas('wishlist_items', [
            'variant_id' => $variant->id,
            'notify_on_restock' => false,
        ]);
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_adding_same_variant_twice_is_idempotent(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $variant->id])
            ->assertCreated();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $variant->id])
            ->assertCreated();

        $this->assertDatabaseCount('wishlist_items', 1);
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_add_item_fails_when_variant_id_missing(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', [])
            ->assertUnprocessable();
    }

    public function test_add_item_fails_when_variant_does_not_exist(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => 999999])
            ->assertUnprocessable();
    }

    public function test_add_item_fails_when_notify_on_restock_is_not_boolean(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', [
                'variant_id' => $variant->id,
                'notify_on_restock' => 'not-a-boolean',
            ])
            ->assertUnprocessable();
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_add_item_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $variant->id])
            ->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'variant' => ['id', 'sku', 'name', 'attributes', 'price', 'available_stock', 'model_3d_url', 'is_active'],
                    'notify_on_restock',
                    'added_at',
                ],
            ])
            ->assertJsonMissingPath('data.wishlist_id')
            ->assertJsonMissingPath('data.variant.reserved_quantity');
    }
}
