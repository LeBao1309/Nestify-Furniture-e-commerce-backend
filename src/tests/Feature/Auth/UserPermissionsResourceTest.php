<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPermissionsResourceTest extends TestCase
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

    public function test_me_returns_flat_sorted_permission_slugs(): void
    {
        $user = $this->userWithRole('order_staff', ['view_dashboard', 'manage_orders']);

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.permissions', ['manage_orders', 'view_dashboard']);
    }

    public function test_super_admin_receives_every_permission_slug(): void
    {
        Permission::firstOrCreate(['slug' => 'manage_orders'], ['display_name' => 'x']);
        Permission::firstOrCreate(['slug' => 'view_audit'], ['display_name' => 'x']);
        $admin = $this->userWithRole('super_admin'); // không gắn permission nào

        $perms = $this->actingAs($admin)->getJson('/api/auth/me')
            ->assertOk()
            ->json('data.permissions');

        $this->assertContains('manage_orders', $perms);
        $this->assertContains('view_audit', $perms);
    }

    public function test_customer_receives_empty_permissions(): void
    {
        $customer = $this->userWithRole('customer');

        $this->actingAs($customer)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.permissions', []);
    }

    public function test_permissions_do_not_leak_protected_columns(): void
    {
        $user = $this->userWithRole('order_staff', ['manage_orders']);

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonMissing(['cloudinary_id'])
            ->assertJsonMissing(['preview_public_id']);
    }
}
