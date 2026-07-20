<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\RoomSceneItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewRoomSceneTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reports_each_placement_and_blocks_out_of_stock_handoff(): void
    {
        $user = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);
        $available = ProductVariant::factory()->create(['stock_quantity' => 2, 'reserved_quantity' => 0]);
        $unavailable = ProductVariant::factory()->create(['stock_quantity' => 0, 'reserved_quantity' => 0]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $available->id]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $unavailable->id]);

        $this->actingAs($user)->getJson("/api/room-scenes/{$scene->id}/review")
            ->assertOk()->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.can_continue', false)
            ->assertJsonPath('data.items.1.reason', 'out_of_stock');
    }
}
