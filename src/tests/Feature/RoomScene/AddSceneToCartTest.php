<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\RoomSceneItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AddSceneToCartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ─── Authentication / Ownership ──────────────────────────────────────────

    public function test_guest_cannot_add_scene_to_cart(): void
    {
        $scene = RoomScene::factory()->create();

        $this->postJson("/api/room-scenes/{$scene->id}/add-to-cart")
            ->assertUnauthorized();
    }

    public function test_user_cannot_add_another_users_scene(): void
    {
        $user = User::factory()->verified()->create();
        $stranger = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $stranger->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/add-to-cart")
            ->assertNotFound();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_adds_scene_items_tagged_with_room(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id, 'name' => 'Phòng khách']);
        $variantA = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $variantB = ProductVariant::factory()->create(['stock_quantity' => 10]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $variantA->id]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $variantB->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/add-to-cart")
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.room.name', 'Phòng khách')
            ->assertJsonPath('meta.skipped', []);

        $this->assertDatabaseHas('cart_items', ['variant_id' => $variantA->id, 'room_scene_id' => $scene->id, 'quantity' => 1]);
        $this->assertDatabaseHas('cart_items', ['variant_id' => $variantB->id, 'room_scene_id' => $scene->id, 'quantity' => 1]);
    }

    public function test_duplicate_placements_aggregate_quantity(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        RoomSceneItem::factory()->count(3)->create(['room_scene_id' => $scene->id, 'variant_id' => $variant->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/add-to-cart")
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $this->assertDatabaseHas('cart_items', [
            'variant_id' => $variant->id,
            'room_scene_id' => $scene->id,
            'quantity' => 3,
        ]);
    }

    // ─── Best-effort / Partial stock ─────────────────────────────────────────

    public function test_skips_out_of_stock_items_and_reports_them(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        $inStock = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $outOfStock = ProductVariant::factory()->outOfStock()->create();
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $inStock->id]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $outOfStock->id]);

        $response = $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/add-to-cart")
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        // The available item went in; the short one is named in skipped, not in the cart.
        $this->assertCount(1, $response->json('meta.skipped'));
        $this->assertDatabaseHas('cart_items', ['variant_id' => $inStock->id]);
        $this->assertDatabaseMissing('cart_items', ['variant_id' => $outOfStock->id]);
    }

    public function test_skips_inactive_items_and_still_adds_active_items(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        $active = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $inactive = ProductVariant::factory()->create(['stock_quantity' => 10, 'is_active' => false]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $active->id]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $inactive->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/add-to-cart")
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonCount(1, 'meta.skipped');

        $this->assertDatabaseHas('cart_items', ['variant_id' => $active->id]);
        $this->assertDatabaseMissing('cart_items', ['variant_id' => $inactive->id]);
    }
}
