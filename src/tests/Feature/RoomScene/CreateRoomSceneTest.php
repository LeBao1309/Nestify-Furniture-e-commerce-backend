<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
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
            ->assertJsonPath('data.width', '5.50')
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.items', []);

        $this->assertDatabaseHas('room_scenes', [
            'user_id' => $user->id,
            'name'    => 'Phòng khách',
        ]);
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
