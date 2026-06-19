<?php

declare(strict_types=1);

namespace Tests\Feature\Address;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateAddressTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_update_address(): void
    {
        $this->patchJson('/api/addresses/1', ['city' => 'HCM'])
            ->assertUnauthorized();
    }

    // ─── Authorization (ownership) ──────────────────────────────────────────

    public function test_user_cannot_update_another_users_address(): void
    {
        $user = User::factory()->verified()->create();
        $other = Address::factory()->create();

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$other->id}", ['city' => 'HCM'])
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->assertDatabaseHas('addresses', ['id' => $other->id, 'city' => $other->city]);
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_update_own_address(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id, 'city' => 'Hà Nội']);

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$address->id}", ['city' => 'Hồ Chí Minh'])
            ->assertOk()
            ->assertJsonPath('data.city', 'Hồ Chí Minh');

        $this->assertDatabaseHas('addresses', ['id' => $address->id, 'city' => 'Hồ Chí Minh']);
    }

    public function test_user_can_partially_update_address(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create([
            'user_id' => $user->id,
            'recipient_name' => 'Nguyễn Văn A',
            'phone' => '0901234567',
        ]);

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$address->id}", ['phone' => '0909999999'])
            ->assertOk()
            ->assertJsonPath('data.phone', '0909999999')
            ->assertJsonPath('data.recipient_name', 'Nguyễn Văn A');
    }

    // ─── Not found ───────────────────────────────────────────────────────────

    public function test_update_returns_404_for_non_existent_address(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->patchJson('/api/addresses/999999', ['city' => 'HCM'])
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_update_fails_when_city_too_long(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$address->id}", ['city' => str_repeat('a', 101)])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['city']]]]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_update_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->patchJson("/api/addresses/{$address->id}", ['city' => 'Đà Nẵng'])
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
