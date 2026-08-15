<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateRoomSceneTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name'   => 'Phòng khách',
            'room_type' => 'living_room',
            'width'  => 5.5,
            'depth'  => 4.2,
            'height' => 2.8,
        ], $overrides);
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_create_room_scene(): void
    {
        $this->postJson('/api/room-scenes', $this->payload())->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_create_room_scene(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Phòng khách')
            ->assertJsonPath('data.room_type', 'living_room')
            ->assertJsonPath('data.width', '5.50')
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.items', []);

        $this->assertDatabaseHas('room_scenes', [
            'user_id' => $user->id,
            'name'    => 'Phòng khách',
            'room_type' => 'living_room',
        ]);
    }

    public function test_user_cannot_create_more_than_eight_rooms_in_their_home(): void
    {
        $user = User::factory()->verified()->create();
        RoomScene::factory()->count(8)->for($user)->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload())
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.fields.room.0', 'Mỗi căn hộ được lưu tối đa 8 phòng.');

        $this->assertDatabaseCount('room_scenes', 8);
    }

    public function test_user_can_persist_floor_obstacles(): void
    {
        $user = User::factory()->verified()->create();
        $obstacle = ['id' => 'door-1', 'type' => 'door_swing', 'x' => 1, 'z' => -1, 'width' => .9, 'depth' => .9, 'rotation' => 1.57];

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload(['obstacles' => [$obstacle]]))
            ->assertCreated()
            ->assertJsonPath('data.obstacles.0.type', 'door_swing')
            ->assertJsonPath('data.obstacles.0.id', 'door-1');

        $this->assertSame('door_swing', RoomScene::firstOrFail()->obstacles[0]['type']);
    }

    public function test_obstacle_type_is_validated(): void
    {
        $user = User::factory()->verified()->create();
        $obstacle = ['id' => 'bad-1', 'type' => 'pool', 'x' => 0, 'z' => 0, 'width' => 1, 'depth' => 1];

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload(['obstacles' => [$obstacle]]))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['obstacles.0.type']]]]);
    }

    public function test_room_type_must_be_a_supported_home_space(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload(['room_type' => 'warehouse']))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['room_type']]]]);
    }

    public function test_user_can_create_room_scene_with_items(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload([
                'items' => [
                    [
                        'variant_id' => $variant->id,
                        'position'   => ['x' => 1.5, 'y' => 0, 'z' => 2],
                        'rotation'   => ['x' => 0, 'y' => 90, 'z' => 0],
                        'scale'      => ['x' => 1, 'y' => 1, 'z' => 1],
                    ],
                ],
            ]))
            ->assertCreated()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.variant.id', $variant->id)
            ->assertJsonPath('data.items.0.position.x', '1.50')
            ->assertJsonPath('data.items.0.rotation.y', '90.00');

        $this->assertDatabaseHas('room_scene_items', [
            'variant_id' => $variant->id,
            'pos_x'      => 1.5,
        ]);
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_create_fails_without_name(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload(['name' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['name']]]]);
    }

    public function test_create_fails_without_dimensions(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload(['width' => null, 'depth' => null, 'height' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['width', 'depth', 'height']]]]);
    }

    public function test_create_fails_with_nonexistent_variant(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload([
                'items' => [['variant_id' => 999999]],
            ]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['items.0.variant_id']]]]);
    }

    public function test_create_rejects_geometry_outside_the_room_or_above_the_floor(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)->postJson('/api/room-scenes', $this->payload([
            'items' => [[
                'variant_id' => $variant->id,
                'position' => ['x' => 9, 'y' => 1, 'z' => 0],
            ]],
        ]))->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => [
                'items.0.position', 'items.0.position.y',
            ]]]]);
    }

    public function test_create_rejects_an_obstacle_crossing_a_wall(): void
    {
        $user = User::factory()->verified()->create();
        $this->actingAs($user)->postJson('/api/room-scenes', $this->payload([
            'obstacles' => [[
                'id' => 'outside', 'type' => 'restricted', 'x' => 2.6, 'z' => 0,
                'width' => 1, 'depth' => 1, 'rotation' => 0,
            ]],
        ]))->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['obstacles.0']]]]);
    }

    public function test_room_dimensions_follow_the_supported_editor_limits(): void
    {
        $user = User::factory()->verified()->create();
        $this->actingAs($user)->postJson('/api/room-scenes', $this->payload(['width' => 31, 'height' => 6]))
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['width', 'height']]]]);
    }

    // ─── Response Shape ──────────────────────────────────────────────────────

    public function test_create_response_does_not_leak_user_id(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes', $this->payload())
            ->assertCreated()
            ->assertJsonMissingPath('data.user_id');
    }
}
