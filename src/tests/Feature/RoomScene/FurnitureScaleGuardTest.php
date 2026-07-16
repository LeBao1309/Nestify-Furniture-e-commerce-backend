<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FurnitureScaleGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_rejects_non_identity_furniture_scale(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/room-scenes', [
            'name' => 'Phòng mới',
            'width' => 5,
            'depth' => 4,
            'height' => 3,
            'items' => [[
                'variant_id' => $variant->id,
                'scale' => ['x' => 2, 'y' => 1, 'z' => 1],
            ]],
        ])->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertSame(
            'Khách hàng không được thay đổi tỉ lệ của nội thất trong Room Planner.',
            $response->json('error.details.fields')['items.0.scale.x'][0],
        );

        $this->assertDatabaseCount('room_scenes', 0);
    }

    public function test_update_rejects_non_identity_furniture_scale_without_replacing_items(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $scene = RoomScene::factory()->for($user)->create();
        $scene->items()->create([
            'variant_id' => $variant->id,
            'pos_x' => 0, 'pos_y' => 0, 'pos_z' => 0,
            'rot_x' => 0, 'rot_y' => 0, 'rot_z' => 0,
            'scale_x' => 1, 'scale_y' => 1, 'scale_z' => 1,
        ]);

        $response = $this->actingAs($user)->patchJson("/api/room-scenes/{$scene->id}", [
            'items' => [[
                'variant_id' => $variant->id,
                'scale' => ['x' => 1, 'y' => 1.5, 'z' => 1],
            ]],
        ])->assertUnprocessable();

        $this->assertSame(
            'Khách hàng không được thay đổi tỉ lệ của nội thất trong Room Planner.',
            $response->json('error.details.fields')['items.0.scale.y'][0],
        );

        $this->assertDatabaseHas('room_scene_items', [
            'room_scene_id' => $scene->id,
            'scale_x' => 1,
            'scale_y' => 1,
            'scale_z' => 1,
        ]);
    }

    public function test_tiny_float_noise_around_identity_is_accepted(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)->postJson('/api/room-scenes', [
            'name' => 'Phòng mới',
            'width' => 5,
            'depth' => 4,
            'height' => 3,
            'items' => [[
                'variant_id' => $variant->id,
                'scale' => ['x' => 1.0000001, 'y' => 1, 'z' => 0.9999999],
            ]],
        ])->assertCreated();
    }
}
