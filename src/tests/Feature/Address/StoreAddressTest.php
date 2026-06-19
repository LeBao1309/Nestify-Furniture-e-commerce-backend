<?php

declare(strict_types=1);

namespace Tests\Feature\Address;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreAddressTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'recipient_name' => 'Nguyễn Văn A',
            'phone' => '0901234567',
            'address_line1' => '123 Đường Láng',
            'city' => 'Hà Nội',
            'province' => 'Hà Nội',
        ], $overrides);
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_store_address(): void
    {
        $this->postJson('/api/addresses', $this->payload())
            ->assertUnauthorized();
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_unverified_user_cannot_store_address(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload())
            ->assertForbidden();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_store_a_new_address(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.recipient_name', 'Nguyễn Văn A')
            // The user's first address is auto-defaulted.
            ->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('addresses', [
            'user_id' => $user->id,
            'recipient_name' => 'Nguyễn Văn A',
            'phone' => '0901234567',
        ]);
    }

    public function test_user_can_store_address_with_optional_fields(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload([
                'address_line2' => 'Tầng 5',
                'postal_code' => '100000',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.address_line2', 'Tầng 5')
            ->assertJsonPath('data.postal_code', '100000');
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_store_fails_when_recipient_name_missing(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload(['recipient_name' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['recipient_name']]]]);
    }

    public function test_store_fails_when_phone_missing(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload(['phone' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['phone']]]]);
    }

    public function test_store_fails_when_address_line1_missing(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload(['address_line1' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['address_line1']]]]);
    }

    public function test_store_fails_when_recipient_name_too_long(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload(['recipient_name' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['recipient_name']]]]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_store_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload())
            ->assertCreated()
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
