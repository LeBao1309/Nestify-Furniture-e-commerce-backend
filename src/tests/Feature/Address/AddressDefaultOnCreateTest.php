<?php

declare(strict_types=1);

namespace Tests\Feature\Address;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressDefaultOnCreateTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'recipient_name' => 'Nguyen Van A',
            'phone'          => '0900000000',
            'address_line1'  => '1 Đường ABC',
            'city'           => 'Hồ Chí Minh',
            'province'       => 'Hồ Chí Minh',
        ], $overrides);
    }

    public function test_the_first_address_becomes_the_default(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload())
            ->assertCreated();

        $this->assertDatabaseHas('addresses', [
            'user_id'    => $user->id,
            'is_default' => true,
        ]);
    }

    public function test_a_subsequent_address_does_not_steal_the_default(): void
    {
        $user = User::factory()->verified()->create();
        Address::factory()->create(['user_id' => $user->id, 'is_default' => true]);

        $this->actingAs($user)
            ->postJson('/api/addresses', $this->payload(['recipient_name' => 'Second']))
            ->assertCreated();

        // Still exactly one default for this user.
        $this->assertSame(
            1,
            Address::where('user_id', $user->id)->where('is_default', true)->count(),
        );
    }
}
