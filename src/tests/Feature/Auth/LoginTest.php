<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_a_token_and_the_user(): void
    {
        $user = User::factory()->verified()->create(['email' => 'jane@gmail.com']);

        $this->postJson('/api/auth/login', [
            'email'    => 'jane@gmail.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'email']]]);
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        User::factory()->verified()->create(['email' => 'jane@gmail.com']);

        $this->postJson('/api/auth/login', [
            'email'    => 'jane@gmail.com',
            'password' => 'wrong-password',
        ])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_login_for_archived_account_returns_403(): void
    {
        User::factory()->verified()->create([
            'email'  => 'archived@gmail.com',
            'status' => UserStatus::Archived,
        ]);

        $this->postJson('/api/auth/login', [
            'email'    => 'archived@gmail.com',
            'password' => 'password',
        ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }

    public function test_me_returns_the_authenticated_user(): void
    {
        $user = User::factory()->verified()->create(['email' => 'jane@gmail.com']);
        Sanctum::actingAs($user);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'jane@gmail.com');
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user  = User::factory()->verified()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->assertSame(0, $user->fresh()->tokens()->count());
    }
}
