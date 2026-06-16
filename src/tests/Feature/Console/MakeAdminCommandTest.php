<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_grants_super_admin_to_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com', 'email_verified_at' => now()]);

        $this->artisan('user:make-admin', ['email' => 'boss@example.com'])
            ->expectsOutputToContain('super_admin')
            ->assertExitCode(0);

        $this->assertTrue($user->fresh()->hasRole('super_admin'));

        // And it actually unlocks the admin area via the real Gate.
        $this->actingAs($user)->getJson('/api/admin/products')->assertOk();
    }

    public function test_it_fails_for_an_unknown_email(): void
    {
        $this->artisan('user:make-admin', ['email' => 'ghost@example.com'])
            ->assertExitCode(1);

        $this->assertDatabaseCount('user_role', 0);
    }

    public function test_it_is_idempotent_when_run_twice(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('user:make-admin', ['email' => 'boss@example.com'])->assertExitCode(0);
        $this->artisan('user:make-admin', ['email' => 'boss@example.com'])->assertExitCode(0);

        // Still exactly one super_admin assignment for this user.
        $this->assertSame(1, $user->fresh()->roles()->where('name', 'super_admin')->count());
    }
}
