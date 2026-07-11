<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionListTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermission(string $slug): User
    {
        $role = Role::create(['name' => 'perm_manager', 'display_name' => 'PM']);
        $permission = Permission::firstOrCreate(['slug' => $slug], ['display_name' => $slug]);
        $role->permissions()->attach($permission->id);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_lists_permissions_for_a_user_manager(): void
    {
        Permission::firstOrCreate(['slug' => 'manage_orders'], ['display_name' => 'Manage Orders']);
        $user = $this->userWithPermission('manage_users');

        $this->actingAs($user)->getJson('/api/admin/permissions')
            ->assertOk()
            ->assertJsonStructure(['data' => [['slug', 'display_name']]])
            ->assertJsonFragment(['slug' => 'manage_orders']);
    }

    public function test_forbidden_without_manage_users(): void
    {
        $user = $this->userWithPermission('manage_orders');

        $this->actingAs($user)->getJson('/api/admin/permissions')->assertStatus(403);
    }
}
