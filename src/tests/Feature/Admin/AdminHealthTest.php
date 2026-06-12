<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AdminHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = User::factory()->create();
        $this->customer = User::factory()->create();

        Gate::define('view_health', fn (User $u) => $u->id === $this->admin->id);
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_admin_can_check_deep_health(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/admin/health/deep')
            ->assertOk()
            ->assertJsonPath('data.database', 'ok')
            ->assertJsonPath('data.redis', 'ok')
            ->assertJsonPath('data.cache', 'ok');
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_check_deep_health(): void
    {
        $this->getJson('/api/admin/health/deep')->assertUnauthorized();
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_customer_without_permission_cannot_check_deep_health(): void
    {
        $this->actingAs($this->customer)
            ->getJson('/api/admin/health/deep')
            ->assertForbidden();
    }

    // ── Response shape ───────────────────────────────────────────────────────

    public function test_deep_health_returns_correct_response_structure(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/admin/health/deep')
            ->assertOk()
            ->assertJsonStructure(['data' => ['database', 'redis', 'cache']]);
    }
}
