<?php

declare(strict_types=1);

namespace Tests\Feature\Address;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListAddressesTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_list_addresses(): void
    {
        $this->getJson('/api/addresses')
            ->assertUnauthorized();
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_unverified_user_cannot_list_addresses(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->getJson('/api/addresses')
            ->assertForbidden();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_list_only_own_addresses(): void
    {
        $user = User::factory()->verified()->create();
        Address::factory()->count(2)->create(['user_id' => $user->id]);
        Address::factory()->create(); // address của user khác

        $this->actingAs($user)
            ->getJson('/api/addresses')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_default_address_is_listed_first(): void
    {
        $user = User::factory()->verified()->create();
        $other = Address::factory()->create(['user_id' => $user->id, 'is_default' => false]);
        $default = Address::factory()->create(['user_id' => $user->id, 'is_default' => true]);

        $response = $this->actingAs($user)
            ->getJson('/api/addresses')
            ->assertOk();

        $response->assertJsonPath('data.0.id', $default->id);
        $response->assertJsonPath('data.1.id', $other->id);
    }

    // ─── Empty result ────────────────────────────────────────────────────────

    public function test_returns_empty_list_when_user_has_no_addresses(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->getJson('/api/addresses')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_list_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson('/api/addresses')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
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
                ],
            ])
            ->assertJsonMissingPath('data.0.user_id');
    }
}
