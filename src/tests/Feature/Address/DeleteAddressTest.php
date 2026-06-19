<?php

declare(strict_types=1);

namespace Tests\Feature\Address;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteAddressTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_delete_address(): void
    {
        $this->deleteJson('/api/addresses/1')
            ->assertUnauthorized();
    }

    // ─── Authorization (ownership) ──────────────────────────────────────────

    public function test_user_cannot_delete_another_users_address(): void
    {
        $user = User::factory()->verified()->create();
        $other = Address::factory()->create();

        $this->actingAs($user)
            ->deleteJson("/api/addresses/{$other->id}")
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->assertDatabaseHas('addresses', ['id' => $other->id]);
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_delete_own_address(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->deleteJson("/api/addresses/{$address->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('addresses', ['id' => $address->id]);
    }

    // ─── Not found ───────────────────────────────────────────────────────────

    public function test_delete_returns_404_for_non_existent_address(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->deleteJson('/api/addresses/999999')
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_delete_returns_no_content_on_success(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->deleteJson("/api/addresses/{$address->id}");

        $response->assertNoContent();
        $this->assertEmpty($response->getContent());
    }
}
