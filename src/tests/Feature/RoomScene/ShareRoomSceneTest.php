<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\RoomSceneItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShareRoomSceneTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_share_room_scene(): void
    {
        $scene = RoomScene::factory()->create();

        $this->postJson("/api/room-scenes/{$scene->id}/share")->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_share_own_scene(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id, 'is_public' => false, 'share_token' => null]);

        $response = $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/share")
            ->assertOk()
            ->assertJsonPath('data.is_public', true);

        $token = $response->json('data.share_token');
        $this->assertNotEmpty($token);

        $this->assertDatabaseHas('room_scenes', [
            'id'          => $scene->id,
            'is_public'   => true,
            'share_token' => $token,
        ]);
    }

    public function test_sharing_is_idempotent(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id, 'is_public' => false, 'share_token' => null]);

        $first  = $this->actingAs($user)->postJson("/api/room-scenes/{$scene->id}/share")->json('data.share_token');
        $second = $this->actingAs($user)->postJson("/api/room-scenes/{$scene->id}/share")->json('data.share_token');

        $this->assertSame($first, $second);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_user_cannot_share_others_scene(): void
    {
        $owner = User::factory()->verified()->create();
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/share")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_share_nonexistent_scene_returns_not_found(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/room-scenes/999999/share')
            ->assertNotFound();
    }

    // ─── Public Share-Token Route ───────────────────────────────────────────

    public function test_anyone_can_view_public_scene_by_token_without_auth(): void
    {
        $scene   = RoomScene::factory()->public()->create();
        $variant = ProductVariant::factory()->create(['price' => 900000]);
        RoomSceneItem::factory()->create(['room_scene_id' => $scene->id, 'variant_id' => $variant->id]);

        $this->getJson("/api/room-scenes/share/{$scene->share_token}")
            ->assertOk()
            ->assertJsonPath('data.id', $scene->id)
            // Shared scene items carry price too (unblocks the shared-page list).
            // Whole-VND price serializes to a JSON integer (see ShowRoomSceneTest).
            ->assertJsonPath('data.items.0.variant.price', 900000);
    }

    public function test_unknown_share_token_returns_not_found(): void
    {
        $this->getJson('/api/room-scenes/share/unknown-token')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_private_scene_is_not_accessible_via_share_token(): void
    {
        $scene = RoomScene::factory()->create(['is_public' => false, 'share_token' => 'some-private-token']);

        $this->getJson("/api/room-scenes/share/{$scene->share_token}")
            ->assertNotFound();
    }
}
