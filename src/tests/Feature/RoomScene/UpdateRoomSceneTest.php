<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\RoomSceneItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateRoomSceneTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_update_room_scene(): void
    {
        $scene = RoomScene::factory()->create();

        $this->patchJson("/api/room-scenes/{$scene->id}", ['name' => 'New name'])
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_update_own_scene_attributes(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id, 'name' => 'Old name']);

        $this->actingAs($user)
            ->patchJson("/api/room-scenes/{$scene->id}", ['name' => 'New name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New name');

        $this->assertDatabaseHas('room_scenes', ['id' => $scene->id, 'name' => 'New name']);
    }

    public function test_user_can_replace_scene_items(): void
    {
        $user    = User::factory()->verified()->create();
        $scene   = RoomScene::factory()->create(['user_id' => $user->id]);
        $oldItem = RoomSceneItem::factory()->create(['room_scene_id' => $scene->id]);
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->patchJson("/api/room-scenes/{$scene->id}", [
                'items' => [['variant_id' => $variant->id]],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.variant.id', $variant->id);

        $this->assertDatabaseMissing('room_scene_items', ['id' => $oldItem->id]);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_user_cannot_update_others_scene(): void
    {
        $owner = User::factory()->verified()->create();
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($user)
            ->patchJson("/api/room-scenes/{$scene->id}", ['name' => 'Hacked'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->assertDatabaseHas('room_scenes', ['id' => $scene->id, 'name' => $scene->name]);
    }

    public function test_update_nonexistent_scene_returns_not_found(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->patchJson('/api/room-scenes/999999', ['name' => 'X'])
            ->assertNotFound();
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_update_fails_with_invalid_width(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->patchJson("/api/room-scenes/{$scene->id}", ['width' => -1])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_update_fails_with_nonexistent_variant(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->patchJson("/api/room-scenes/{$scene->id}", [
                'items' => [['variant_id' => 999999]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_room_cannot_be_shrunk_past_an_existing_confirmed_item(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create([
            'user_id' => $user->id,
            'width' => 6,
            'depth' => 6,
        ]);
        $variant = ProductVariant::factory()->create([
            'width_cm' => 200,
            'depth_cm' => 100,
            'model_scaled_at' => now(),
        ]);
        RoomSceneItem::factory()->create([
            'room_scene_id' => $scene->id,
            'variant_id' => $variant->id,
            'pos_x' => 1.5,
            'pos_y' => 0,
            'pos_z' => 0,
            'rot_y' => 0,
        ]);

        $response = $this->actingAs($user)
            ->patchJson("/api/room-scenes/{$scene->id}", ['width' => 4]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertSame(
            'Nội thất phải nằm hoàn toàn bên trong phòng.',
            $response->json('error.details.fields')['items.0.position'][0],
        );

        $this->assertDatabaseHas('room_scenes', ['id' => $scene->id, 'width' => 6]);
    }
}
