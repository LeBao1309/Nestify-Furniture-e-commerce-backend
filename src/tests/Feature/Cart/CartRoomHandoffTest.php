<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CartRoomHandoffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_add_with_room_tags_item_and_exposes_room(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $room    = RoomScene::factory()->create(['user_id' => $user->id, 'name' => 'Phòng khách của tôi']);

        $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id'    => $variant->id,
                'quantity'      => 1,
                'room_scene_id' => $room->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.room.id', $room->id)
            ->assertJsonPath('data.items.0.room.name', 'Phòng khách của tôi');

        $this->assertDatabaseHas('cart_items', [
            'variant_id'    => $variant->id,
            'room_scene_id' => $room->id,
        ]);
    }

    public function test_add_without_room_leaves_tag_null_and_omits_room(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);

        $response = $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id' => $variant->id,
                'quantity'   => 1,
            ])
            ->assertOk();

        $this->assertNull($response->json('data.items.0.room'));

        $this->assertDatabaseHas('cart_items', [
            'variant_id'    => $variant->id,
            'room_scene_id' => null,
        ]);
    }

    public function test_merge_with_null_add_preserves_existing_room_tag(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $room    = RoomScene::factory()->create(['user_id' => $user->id]);

        // First add carries the room context.
        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id'    => $variant->id,
            'quantity'      => 1,
            'room_scene_id' => $room->id,
        ])->assertOk();

        // A plain re-add (no room) must NOT erase the earlier confirmation.
        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => 1,
        ])->assertOk();

        $this->assertDatabaseHas('cart_items', [
            'variant_id'    => $variant->id,
            'room_scene_id' => $room->id,
            'quantity'      => 2,
        ]);
    }

    public function test_merge_with_new_room_overwrites_tag_latest_wins(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $roomA   = RoomScene::factory()->create(['user_id' => $user->id]);
        $roomB   = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id'    => $variant->id,
            'quantity'      => 1,
            'room_scene_id' => $roomA->id,
        ])->assertOk();

        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id'    => $variant->id,
            'quantity'      => 1,
            'room_scene_id' => $roomB->id,
        ])->assertOk();

        $this->assertDatabaseHas('cart_items', [
            'variant_id'    => $variant->id,
            'room_scene_id' => $roomB->id,
            'quantity'      => 2,
        ]);
    }

    public function test_rejects_room_belonging_to_another_user(): void
    {
        $user      = User::factory()->verified()->create();
        $stranger  = User::factory()->verified()->create();
        $variant   = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $foreignRoom = RoomScene::factory()->create(['user_id' => $stranger->id]);

        $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id'    => $variant->id,
                'quantity'      => 1,
                'room_scene_id' => $foreignRoom->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['room_scene_id']]]]);

        $this->assertDatabaseMissing('cart_items', ['variant_id' => $variant->id]);
    }

    public function test_deleting_room_clears_the_tag(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $room    = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id'    => $variant->id,
            'quantity'      => 1,
            'room_scene_id' => $room->id,
        ])->assertOk();

        $room->delete();

        // nullOnDelete: the tag retires, the callback disappears (no fake callback).
        $this->assertDatabaseHas('cart_items', [
            'variant_id'    => $variant->id,
            'room_scene_id' => null,
        ]);
    }
}
