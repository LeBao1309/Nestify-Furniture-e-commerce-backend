<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = User::factory()->create();
        $this->customer = User::factory()->create();

        Gate::define('manage_users', fn (User $u) => $u->id === $this->admin->id);
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_admin_can_list_users(): void
    {
        User::factory()->count(3)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'email', 'status', 'roles']],
                'meta' => ['pagination' => ['total', 'page', 'last_page', 'per_page']],
            ]);
    }

    public function test_admin_can_search_users_by_email(): void
    {
        User::factory()->create(['email' => 'findme@example.com']);
        User::factory()->create(['email' => 'other@example.com']);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/users?search=findme')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'findme@example.com');
    }

    public function test_admin_can_assign_roles_to_user(): void
    {
        $user  = User::factory()->create();
        $role1 = Role::create(['name' => 'editor', 'display_name' => 'Editor']);
        $role2 = Role::create(['name' => 'support', 'display_name' => 'Support']);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$user->id}/roles", ['role_ids' => [$role1->id, $role2->id]])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonCount(2, 'data.roles');

        $this->assertDatabaseHas('user_role', ['user_id' => $user->id, 'role_id' => $role1->id]);
        $this->assertDatabaseHas('user_role', ['user_id' => $user->id, 'role_id' => $role2->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'user', 'entity_id' => $user->id, 'action' => 'user.assign_roles']);
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_list_users(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }

    public function test_guest_cannot_assign_roles(): void
    {
        $user = User::factory()->create();

        $this->patchJson("/api/admin/users/{$user->id}/roles", ['role_ids' => []])
            ->assertUnauthorized();
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_customer_without_permission_cannot_list_users(): void
    {
        $this->actingAs($this->customer)
            ->getJson('/api/admin/users')
            ->assertForbidden();
    }

    public function test_customer_without_permission_cannot_assign_roles(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'editor', 'display_name' => 'Editor']);

        $this->actingAs($this->customer)
            ->patchJson("/api/admin/users/{$user->id}/roles", ['role_ids' => [$role->id]])
            ->assertForbidden();
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_assign_roles_fails_without_role_ids(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$user->id}/roles", [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_assign_roles_fails_with_nonexistent_role_id(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$user->id}/roles", ['role_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    // ── Not found ─────────────────────────────────────────────────────────────

    public function test_assign_roles_user_not_found(): void
    {
        $role = Role::create(['name' => 'editor', 'display_name' => 'Editor']);

        $this->actingAs($this->admin)
            ->patchJson('/api/admin/users/999999/roles', ['role_ids' => [$role->id]])
            ->assertNotFound();
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_assign_roles_returns_correct_response_structure(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'editor', 'display_name' => 'Editor']);

        $response = $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$user->id}/roles", ['role_ids' => [$role->id]])
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'name', 'email', 'status', 'roles', 'email_verified_at'],
            ]);

        $response->assertJsonMissingPath('data.password');
    }
}
