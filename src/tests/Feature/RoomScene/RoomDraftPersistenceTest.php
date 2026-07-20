<?php

declare(strict_types=1);

namespace Tests\Feature\RoomScene;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomDraftPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_resume_a_valid_draft_with_its_secret_token(): void
    {
        $payload = $this->payload();
        $token = $this->postJson('/api/room-drafts', $payload)
            ->assertCreated()
            ->assertJsonMissingPath('data.payload')
            ->json('data.token');

        $this->getJson("/api/room-drafts/{$token}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Phòng đang cân nhắc')
            ->assertJsonPath('data.width', 4);
    }

    public function test_customer_claims_a_draft_once_and_receives_a_saved_room(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $token = $this->postJson('/api/room-drafts', $this->payload())->json('data.token');

        $this->actingAs($user)->postJson("/api/room-drafts/{$token}/claim")
            ->assertCreated()
            ->assertJsonPath('data.name', 'Phòng đang cân nhắc');

        $this->assertDatabaseHas('room_scenes', ['user_id' => $user->id, 'name' => 'Phòng đang cân nhắc']);
        $this->actingAs($user)->postJson("/api/room-drafts/{$token}/claim")->assertNotFound();
    }

    public function test_expired_draft_cannot_be_resumed(): void
    {
        $token = $this->postJson('/api/room-drafts', $this->payload())->json('data.token');
        $this->travel(31)->days();

        $this->getJson("/api/room-drafts/{$token}")->assertNotFound();
    }

    private function payload(): array
    {
        return [
            'name' => 'Phòng đang cân nhắc',
            'description' => '',
            'width' => 4,
            'depth' => 5,
            'height' => 2.8,
            'items' => [],
        ];
    }
}
