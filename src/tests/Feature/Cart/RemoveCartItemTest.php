<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RemoveCartItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function addItemToCart(User $user, ProductVariant $variant, int $quantity = 1): int
    {
        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => $quantity,
        ]);

        return $user->cart->items()->where('variant_id', $variant->id)->first()->id;
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_remove_cart_item(): void
    {
        $this->deleteJson('/api/cart/items/1')
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_remove_item_from_cart(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItemToCart($user, $variant);

        $this->actingAs($user)
            ->deleteJson("/api/cart/items/{$itemId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('cart_items', ['id' => $itemId]);
    }

    public function test_cart_is_empty_after_removing_only_item(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItemToCart($user, $variant);

        $this->actingAs($user)->deleteJson("/api/cart/items/{$itemId}");

        $this->actingAs($user)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.total', 0.0);
    }

    public function test_user_can_undo_a_removal_with_quantity_and_room_context_intact(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $room = RoomScene::factory()->create(['user_id' => $user->id, 'name' => 'Phòng khách']);
        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 2,
            'room_scene_id' => $room->id,
        ])->assertOk();
        $itemId = $user->cart->items()->where('variant_id', $variant->id)->value('id');

        $removal = $this->actingAs($user)
            ->postJson("/api/cart/items/{$itemId}/removal")
            ->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonStructure(['meta' => ['removal' => ['restore_token', 'expires_at']]]);

        $token = $removal->json('meta.removal.restore_token');
        $this->actingAs($user)
            ->postJson("/api/cart/removals/{$token}/restore")
            ->assertOk()
            ->assertJsonPath('data.items.0.variant.id', $variant->id)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.room.id', $room->id);

        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $user->cart->id,
            'variant_id' => $variant->id,
            'room_scene_id' => $room->id,
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('cart_item_removals', ['user_id' => $user->id, 'restored_at' => now()]);
    }

    public function test_restore_token_is_private_single_use_and_expires(): void
    {
        $user = User::factory()->verified()->create();
        $other = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItemToCart($user, $variant);
        $token = $this->actingAs($user)
            ->postJson("/api/cart/items/{$itemId}/removal")
            ->json('meta.removal.restore_token');

        $this->actingAs($other)
            ->postJson("/api/cart/removals/{$token}/restore")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CART_RESTORE_NOT_FOUND');

        $this->actingAs($user)
            ->postJson("/api/cart/removals/{$token}/restore")
            ->assertOk()
            ->assertJsonPath('meta.already_restored', false);
        $this->actingAs($user)
            ->postJson("/api/cart/removals/{$token}/restore")
            ->assertOk()
            ->assertJsonPath('meta.already_restored', true)
            ->assertJsonPath('data.items.0.quantity', 1);
        $this->assertSame(1, $user->cart->items()->where('variant_id', $variant->id)->value('quantity'));

        $secondVariant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $secondItem = $this->addItemToCart($user, $secondVariant);
        $expiredToken = $this->actingAs($user)
            ->postJson("/api/cart/items/{$secondItem}/removal")
            ->json('meta.removal.restore_token');
        $this->travel(6)->minutes();

        $this->actingAs($user)
            ->postJson("/api/cart/removals/{$expiredToken}/restore")
            ->assertStatus(410)
            ->assertJsonPath('error.code', 'CART_RESTORE_EXPIRED');
    }

    public function test_restore_rechecks_current_stock_without_consuming_the_token(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 2]);
        $itemId = $this->addItemToCart($user, $variant, 2);
        $token = $this->actingAs($user)
            ->postJson("/api/cart/items/{$itemId}/removal")
            ->json('meta.removal.restore_token');
        $variant->update(['stock_quantity' => 1]);

        $this->actingAs($user)
            ->postJson("/api/cart/removals/{$token}/restore")
            ->assertConflict()
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK');
        $this->assertDatabaseHas('cart_item_removals', ['token_hash' => hash('sha256', $token), 'restored_at' => null]);

        $variant->update(['stock_quantity' => 2]);
        $this->actingAs($user)->postJson("/api/cart/removals/{$token}/restore")->assertOk();
    }

    // ─── Authorization (Ownership) ───────────────────────────────────────────

    public function test_user_cannot_remove_other_users_cart_item(): void
    {
        $user1 = User::factory()->verified()->create();
        $user2 = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItemToCart($user1, $variant);

        $this->actingAs($user2)
            ->deleteJson("/api/cart/items/{$itemId}")
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        // Item should still exist
        $this->assertDatabaseHas('cart_items', ['id' => $itemId]);
    }

    // ─── Not Found ───────────────────────────────────────────────────────────

    public function test_remove_returns_404_for_non_existent_item(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->deleteJson('/api/cart/items/99999')
            ->assertNotFound();
    }
}
