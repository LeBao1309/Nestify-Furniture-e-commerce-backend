<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\RoomSceneItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListRoomScenesTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_list_room_scenes(): void
    {
        $this->getJson('/api/room-scenes')->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_list_own_room_scenes(): void
    {
        $user = User::factory()->verified()->create();
        RoomScene::factory()->count(3)->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson('/api/room-scenes')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'description', 'width', 'depth', 'height', 'is_public', 'share_token', 'items', 'created_at']],
                'meta' => [
                    'limits' => ['max_rooms', 'remaining_rooms'],
                    'pagination' => ['total', 'page', 'last_page', 'per_page'],
                ],
            ])
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.limits.max_rooms', 8)
            ->assertJsonPath('meta.limits.remaining_rooms', 5);
    }

    public function test_listed_scene_items_include_name_and_price(): void
    {
        $user    = User::factory()->verified()->create();
        $scene   = RoomScene::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create(['price' => 750000]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $variant->id]);

        $this->actingAs($user)
            ->getJson('/api/room-scenes')
            ->assertOk()
            // Whole-VND price serializes to a JSON integer (see ShowRoomSceneTest).
            ->assertJsonPath('data.0.items.0.variant.price', 750000)
            ->assertJsonStructure([
                'data' => [['items' => [['variant' => ['id', 'sku', 'name', 'price', 'model_3d_url']]]]],
            ]);
    }

    public function test_list_does_not_include_other_users_scenes(): void
    {
        $user      = User::factory()->verified()->create();
        $otherUser = User::factory()->verified()->create();

        RoomScene::factory()->create(['user_id' => $user->id]);
        RoomScene::factory()->count(2)->create(['user_id' => $otherUser->id]);

        $this->actingAs($user)
            ->getJson('/api/room-scenes')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
