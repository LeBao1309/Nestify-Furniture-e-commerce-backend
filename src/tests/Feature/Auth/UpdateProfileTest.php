<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_their_name(): void
    {
        $user = User::factory()->verified()->create(['name' => 'Tên Cũ']);

        $this->actingAs($user)
            ->patchJson('/api/auth/profile', ['name' => 'Tên Mới'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Tên Mới');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Tên Mới']);
    }

    public function test_user_can_change_password_with_correct_current_password(): void
    {
        $user = User::factory()->verified()->create(['password' => Hash::make('old-password-123')]);

        $this->actingAs($user)
            ->patchJson('/api/auth/profile', [
                'name'                  => $user->name,
                'current_password'      => 'old-password-123',
                'password'              => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
    }

    public function test_password_change_fails_with_wrong_current_password(): void
    {
        $user = User::factory()->verified()->create(['password' => Hash::make('old-password-123')]);

        $this->actingAs($user)
            ->patchJson('/api/auth/profile', [
                'name'                  => $user->name,
                'current_password'      => 'wrong-password',
                'password'              => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->patchJson('/api/auth/profile', [
                'name'                  => $user->name,
                'password'              => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_name_is_required(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->patchJson('/api/auth/profile', ['name' => ''])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->patchJson('/api/auth/profile', ['name' => 'X'])->assertUnauthorized();
    }
}
