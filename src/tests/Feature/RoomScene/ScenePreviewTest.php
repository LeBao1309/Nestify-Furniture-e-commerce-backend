<?php

namespace Tests\Feature\RoomScene;

use App\Models\RoomScene;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ScenePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_uploads_preview_sets_url_and_hides_public_id(): void
    {
        $this->mock(MediaService::class, function ($m) {
            $m->shouldReceive('uploadRaw')->once()->andReturn(['url' => 'https://cdn/x.png', 'public_id' => 'pid1']);
            $m->shouldReceive('destroyRaw')->never();
        });
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $res = $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/preview", ['image' => UploadedFile::fake()->image('p.png')])
            ->assertOk()
            ->assertJsonPath('data.preview_url', 'https://cdn/x.png');
        $this->assertArrayNotHasKey('preview_public_id', $res->json('data'));
        $this->assertDatabaseHas('room_scenes', ['id' => $scene->id, 'preview_public_id' => 'pid1']);
    }

    public function test_replacing_preview_destroys_the_old_asset(): void
    {
        $this->mock(MediaService::class, function ($m) {
            $m->shouldReceive('uploadRaw')->once()->andReturn(['url' => 'https://cdn/new.png', 'public_id' => 'new']);
            $m->shouldReceive('destroyRaw')->once()->with('old');
        });
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id, 'preview_public_id' => 'old', 'preview_url' => 'https://cdn/old.png']);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/preview", ['image' => UploadedFile::fake()->image('p.png')])
            ->assertOk();
    }

    public function test_non_owner_cannot_upload_preview(): void
    {
        $owner = User::factory()->verified()->create();
        $other = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($other)
            ->postJson("/api/room-scenes/{$scene->id}/preview", ['image' => UploadedFile::fake()->image('p.png')])
            ->assertNotFound();
    }

    public function test_invalid_file_is_rejected(): void
    {
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/room-scenes/{$scene->id}/preview", ['image' => 'not-a-file'])
            ->assertStatus(422);
    }

    public function test_deleting_scene_cleans_up_preview_asset(): void
    {
        $this->mock(MediaService::class, function ($m) {
            $m->shouldReceive('destroyRaw')->once()->with('pid');
        });
        $user  = User::factory()->verified()->create();
        $scene = RoomScene::factory()->create(['user_id' => $user->id, 'preview_public_id' => 'pid']);

        $this->actingAs($user)->deleteJson("/api/room-scenes/{$scene->id}")->assertNoContent();
    }
}
