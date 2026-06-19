<?php

declare(strict_types=1);

namespace Tests\Feature\Address;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetDefaultAddressTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_set_default_address(): void
    {
        $this->patchJson('/api/addresses/1/default')
            ->assertUnauthorized();
    }

    // ─── Authorization (ownership) ──────────────────────────────────────────

    public function test_user_cannot_set_default_for_another_users_address(): void
    {
        $user = User::factory()->verified()->create();
        $other = Address::factory()->create(['is_default' => false]);

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$other->id}/default")
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->assertDatabaseHas('addresses', ['id' => $other->id, 'is_default' => false]);
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_set_default_address_and_old_default_is_unset(): void
    {
        $user = User::factory()->verified()->create();
        $addr1 = Address::factory()->create(['user_id' => $user->id, 'is_default' => true]);
        $addr2 = Address::factory()->create(['user_id' => $user->id, 'is_default' => false]);

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$addr2->id}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertTrue($addr2->fresh()->is_default);
        $this->assertFalse($addr1->fresh()->is_default);
    }

    // ─── Not found ───────────────────────────────────────────────────────────

    public function test_set_default_returns_404_for_non_existent_address(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->patchJson('/api/addresses/999999/default')
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_set_default_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id, 'is_default' => false]);

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$address->id}/default")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'recipient_name',
                    'phone',
                    'address_line1',
                    'address_line2',
                    'city',
                    'province',
                    'postal_code',
                    'is_default',
                ],
            ])
            ->assertJsonMissingPath('data.user_id');
    }
}
