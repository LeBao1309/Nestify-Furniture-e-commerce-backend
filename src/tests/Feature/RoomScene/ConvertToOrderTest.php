<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\Address;
use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\RoomSceneItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ConvertToOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Idempotency-Key', 'scene-convert-default-test-key');
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_convert_scene_to_order(): void
    {
        $scene = RoomScene::factory()->create();

        $this->postJson("/api/room-scenes/{$scene->id}/convert-to-order", ['address_id' => 1])
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_convert_scene_to_order(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 500000,
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
        ]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $variant->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/convert-to-order", ['address_id' => $address->id])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_confirmation')
            ->assertJsonPath('data.total', 500000);

        $this->assertDatabaseHas('orders', [
            'user_id' => $user->id,
            'status' => 'pending_confirmation',
        ]);

        // Inventory should be reserved for the converted item
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'reserved_quantity' => 1,
        ]);
    }

    public function test_staff_cannot_convert_scene_to_order(): void
    {
        $staff = $this->makeSuperAdmin(User::factory()->verified()->create());
        $address = Address::factory()->create(['user_id' => $staff->id]);
        $scene = RoomScene::factory()->create(['user_id' => $staff->id]);
        $variant = ProductVariant::factory()->create(['price' => 500000, 'stock_quantity' => 10, 'reserved_quantity' => 0]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $variant->id]);

        $this->actingAs($staff)
            ->postJson("/api/room-scenes/{$scene->id}/convert-to-order", ['address_id' => $address->id])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'STAFF_CANNOT_PURCHASE');

        $this->assertDatabaseMissing('orders', ['user_id' => $staff->id]);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_user_cannot_convert_others_scene_to_order(): void
    {
        $owner = User::factory()->verified()->create();
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $scene = RoomScene::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/convert-to-order", ['address_id' => $address->id])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_convert_to_order_fails_without_address_id(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/convert-to-order", [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_convert_to_order_fails_with_nonexistent_address(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/convert-to-order", ['address_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_convert_to_order_fails_when_scene_has_no_items(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/convert-to-order", ['address_id' => $address->id])
            ->assertStatus(422);
    }

    // ─── Atomicity ───────────────────────────────────────────────────────────

    public function test_a_failed_conversion_does_not_destroy_the_existing_cart(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        // The user already has something in their cart.
        $kept = ProductVariant::factory()->create(['price' => 100000, 'stock_quantity' => 10, 'reserved_quantity' => 0]);
        $this->actingAs($user)
            ->postJson('/api/cart/items', ['variant_id' => $kept->id, 'quantity' => 1])
            ->assertOk();

        // The scene references an out-of-stock variant, so the conversion will fail
        // at inventory reservation.
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        $oos = ProductVariant::factory()->create(['stock_quantity' => 0, 'reserved_quantity' => 0]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $oos->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/convert-to-order", ['address_id' => $address->id])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK');

        // The original cart must survive a failed conversion (must be atomic).
        $this->assertDatabaseHas('cart_items', ['variant_id' => $kept->id]);
        $this->assertDatabaseMissing('cart_items', ['variant_id' => $oos->id]);
    }
}
