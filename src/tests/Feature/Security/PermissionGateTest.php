<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies the REAL authorization wiring (Gate::before in AppServiceProvider)
 * resolves permissions from the database — not via faked Gate::define stubs.
 */
class PermissionGateTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $roleName, array $permissionSlugs = []): User
    {
        $role = Role::create(['name' => $roleName, 'display_name' => ucfirst($roleName)]);

        foreach ($permissionSlugs as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['display_name' => $slug]);
            $role->permissions()->attach($permission->id);
        }

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_super_admin_passes_every_permission_check(): void
    {
        $admin = $this->userWithRole('super_admin'); // no explicit perms — bypasses via role

        $this->actingAs($admin)->getJson('/api/admin/products')->assertOk();
        $this->actingAs($admin)->getJson('/api/admin/audit-logs')->assertOk();
    }

    public function test_customer_without_admin_role_is_forbidden(): void
    {
        $customer = $this->userWithRole('customer');

        $this->actingAs($customer)->getJson('/api/admin/products')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_role_grants_only_its_assigned_permissions(): void
    {
        // A limited staff role that can view audit logs but nothing else.
        $auditor = $this->userWithRole('auditor', ['view_audit']);

        $this->actingAs($auditor)->getJson('/api/admin/audit-logs')->assertOk();

        $this->actingAs($auditor)->getJson('/api/admin/products')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }
}
