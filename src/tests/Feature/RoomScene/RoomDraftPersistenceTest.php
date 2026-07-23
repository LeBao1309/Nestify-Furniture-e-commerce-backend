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

        $this->assertSame(64, strlen($token));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $token);

        $this->withHeader('X-Room-Draft-Token', $token)->getJson('/api/room-drafts/current')
            ->assertOk()
            ->assertJsonPath('data.name', 'Phòng đang cân nhắc')
            ->assertJsonPath('data.width', 4);
    }

    public function test_draft_token_transport_uses_the_header_and_not_the_url_path(): void
    {
        $token = $this->postJson('/api/room-drafts', $this->payload())->json('data.token');
        $updatedPayload = [...$this->payload(), 'name' => 'Phòng đã chỉnh'];

        $this->putJson("/api/room-drafts/{$token}", $updatedPayload)->assertNotFound();

        $this->withHeader('X-Room-Draft-Token', $token)
            ->putJson('/api/room-drafts/current', $updatedPayload)
            ->assertOk();

        $this->withHeader('X-Room-Draft-Token', $token)
            ->getJson('/api/room-drafts/current')
            ->assertOk()
            ->assertJsonPath('data.name', 'Phòng đã chỉnh');
    }

    public function test_customer_claims_a_draft_once_and_receives_a_saved_room(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $token = $this->postJson('/api/room-drafts', $this->payload())->json('data.token');

        $this->withHeader('X-Room-Draft-Token', $token)->actingAs($user)->postJson('/api/room-drafts/claim')
            ->assertCreated()
            ->assertJsonPath('data.name', 'Phòng đang cân nhắc');

        $this->assertDatabaseHas('room_scenes', ['user_id' => $user->id, 'name' => 'Phòng đang cân nhắc']);
        $this->withHeader('X-Room-Draft-Token', $token)->actingAs($user)->postJson('/api/room-drafts/claim')->assertNotFound();
    }

    public function test_expired_draft_cannot_be_resumed(): void
    {
        $token = $this->postJson('/api/room-drafts', $this->payload())->json('data.token');
        $this->travel(31)->days();

        $this->withHeader('X-Room-Draft-Token', $token)->getJson('/api/room-drafts/current')->assertNotFound();
    }

    public function test_claim_attempts_are_rate_limited_by_draft_token(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $token = str_repeat('A', 64);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeader('X-Room-Draft-Token', $token)->actingAs($user)->postJson('/api/room-drafts/claim')->assertNotFound();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeader('X-Room-Draft-Token', $token)->actingAs($user)->postJson('/api/room-drafts/claim')->assertTooManyRequests();
    }

    public function test_claim_attempts_are_also_rate_limited_by_ip_across_tokens(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $token = str_pad((string) $attempt, 64, 'B');
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->withHeader('X-Room-Draft-Token', $token)->actingAs($user)->postJson('/api/room-drafts/claim')->assertNotFound();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->withHeader('X-Room-Draft-Token', str_repeat('C', 64))->actingAs($user)
            ->postJson('/api/room-drafts/claim')
            ->assertTooManyRequests();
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
