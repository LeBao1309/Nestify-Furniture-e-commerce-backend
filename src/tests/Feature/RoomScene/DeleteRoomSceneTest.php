<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteRoomSceneTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_delete_room_scene(): void
    {
        $scene = RoomScene::factory()->create();

        $this->deleteJson("/api/room-scenes/{$scene->id}")->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_delete_own_scene(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->deleteJson("/api/room-scenes/{$scene->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('room_scenes', ['id' => $scene->id]);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_user_cannot_delete_others_scene(): void
    {
        $owner = User::factory()->verified()->create();
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($user)
            ->deleteJson("/api/room-scenes/{$scene->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->assertDatabaseHas('room_scenes', ['id' => $scene->id]);
    }

    public function test_delete_nonexistent_scene_returns_not_found(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->deleteJson('/api/room-scenes/999999')
            ->assertNotFound();
    }
}
