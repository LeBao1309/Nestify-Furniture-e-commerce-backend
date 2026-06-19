<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowRoomSceneTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_view_room_scene(): void
    {
        $scene = RoomScene::factory()->create();

        $this->getJson("/api/room-scenes/{$scene->id}")->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_owner_can_view_own_private_scene(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson("/api/room-scenes/{$scene->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $scene->id)
            ->assertJsonStructure([
                'data' => ['id', 'name', 'description', 'width', 'depth', 'height', 'is_public', 'share_token', 'items', 'created_at'],
            ]);
    }

    public function test_user_can_view_public_scene_of_another_user(): void
    {
        $owner = User::factory()->verified()->create();
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->public()->create(['user_id' => $owner->id]);

        $this->actingAs($user)
            ->getJson("/api/room-scenes/{$scene->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $scene->id);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_private_scene_of_another_user_returns_forbidden(): void
    {
        $owner = User::factory()->verified()->create();
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($user)
            ->getJson("/api/room-scenes/{$scene->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    // ─── Not Found ───────────────────────────────────────────────────────────

    public function test_show_nonexistent_scene_returns_not_found(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->getJson('/api/room-scenes/999999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }
}
