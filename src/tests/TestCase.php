<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use App\Services\Ai\VertexTokenProvider;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Queued listeners must execute deterministically during feature tests.
        // Override cached/local environment configuration so Notification::fake()
        // observes listener-driven notifications without requiring a queue worker.
        config(['queue.default' => 'sync']);

        $this->app->instance(VertexTokenProvider::class, new class implements VertexTokenProvider
        {
            public function getToken(): string
            {
                return 'test-token';
            }
        });
    }

    /**
     * Create (or promote) a user to the super_admin role so they pass every
     * permission check via the real authorization Gate (AppServiceProvider).
     *
     * Use this in feature tests instead of stubbing Gate::define(...), so tests
     * exercise the actual role → permission wiring.
     */
    protected function makeSuperAdmin(?User $user = null): User
    {
        $user ??= User::factory()->create(['email_verified_at' => now()]);
        $role = Role::firstOrCreate(['name' => 'super_admin'], ['display_name' => 'Super Admin']);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }
}
