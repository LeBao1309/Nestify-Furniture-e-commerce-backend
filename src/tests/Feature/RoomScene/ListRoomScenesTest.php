<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\RoomScene;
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
                'meta' => ['pagination' => ['total', 'page', 'last_page', 'per_page']],
            ])
            ->assertJsonPath('meta.pagination.total', 3);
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
