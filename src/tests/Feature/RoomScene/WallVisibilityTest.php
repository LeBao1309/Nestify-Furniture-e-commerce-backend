<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WallVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name'   => 'Phòng khách',
            'width'  => 4,
            'depth'  => 5,
            'height' => 3,
        ], $overrides);
    }

    public function test_walls_default_to_true_when_not_sent_on_create(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.wall_back', true)
            ->assertJsonPath('data.wall_left', true)
            ->assertJsonPath('data.wall_right', true);
    }

    public function test_walls_are_saved_and_returned_when_sent_on_create(): void
    {
        $user = User::factory()->verified()->create();

        $created = $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload([
                'wall_back'  => true,
                'wall_left'  => false,
                'wall_right' => true,
            ]))
            ->assertCreated();

        $id = $created->json('data.id');

        $this->actingAs($user)
            ->getJson("/api/room-scenes/{$id}")
            ->assertOk()
            ->assertJsonPath('data.wall_left', false)
            ->assertJsonPath('data.wall_right', true);
    }

    public function test_patch_can_change_wall_visibility(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->patchJson("/api/room-scenes/{$scene->id}", ['wall_back' => false])
            ->assertOk()
            ->assertJsonPath('data.wall_back', false);
    }

    public function test_resource_does_not_leak_preview_public_id(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson("/api/room-scenes/{$scene->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.preview_public_id');
    }
}
