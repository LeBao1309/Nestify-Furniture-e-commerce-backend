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

    public function test_cannot_add_an_inactive_variant(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['is_active' => false]);

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $variant->id])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertDatabaseMissing('wishlist_items', ['variant_id' => $variant->id]);
    }

    public function test_adding_same_product_again_updates_the_saved_variant(): void
    {
        $user = User::factory()->verified()->create();
        $initialLowest = ProductVariant::factory()->create(['price' => 100000]);
        $newLowest = ProductVariant::factory()->create([
            'product_id' => $initialLowest->product_id,
            'price' => 200000,
        ]);

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $initialLowest->id])
            ->assertCreated();

        // A catalog price change makes the other active variant deterministic-lowest.
        $initialLowest->update(['price' => 300000]);
        $newLowest->update(['price' => 50000]);
        $deterministicVariant = ProductVariant::query()
            ->where('product_id', $initialLowest->product_id)
            ->where('is_active', true)
            ->orderBy('price')
            ->orderBy('id')
            ->firstOrFail();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items', ['variant_id' => $deterministicVariant->id])
            ->assertCreated()
            ->assertJsonPath('data.variant.id', $newLowest->id);

        $this->assertDatabaseCount('wishlist_items', 1);
        $this->assertDatabaseHas('wishlist_items', [
            'product_id' => $initialLowest->product_id,
            'variant_id' => $newLowest->id,
        ]);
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
