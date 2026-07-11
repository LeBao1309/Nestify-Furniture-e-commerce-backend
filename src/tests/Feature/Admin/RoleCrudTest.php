<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleCrudTest extends TestCase
{
    use RefreshDatabase;

    private function userManager(): User
    {
        $role = Role::create(['name' => 'um', 'display_name' => 'UM']);
        $perm = Permission::firstOrCreate(['slug' => 'manage_users'], ['display_name' => 'Manage Users']);
        $role->permissions()->attach($perm->id);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_creates_role_with_slugified_name_and_syncs_permissions(): void
    {
        Permission::firstOrCreate(['slug' => 'manage_orders'], ['display_name' => 'Manage Orders']);

        $res = $this->actingAs($this->userManager())->postJson('/api/admin/roles', [
            'display_name' => 'Nhân viên kho',
            'permissions'  => ['manage_orders'],
        ])->assertCreated();

        $this->assertSame('nhan_vien_kho', $res->json('data.name'));
        $this->assertContains('manage_orders', $res->json('data.permissions'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.create']);
    }

    public function test_duplicate_name_returns_422(): void
    {
        Role::create(['name' => 'nhan_vien_kho', 'display_name' => 'Cũ']);

        $this->actingAs($this->userManager())->postJson('/api/admin/roles', [
            'display_name' => 'Nhân viên kho',
            'permissions'  => [],
        ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_updates_display_name_and_permissions_but_not_name(): void
    {
        $manageOrders = Permission::firstOrCreate(['slug' => 'manage_orders'], ['display_name' => 'MO']);
        $viewDash = Permission::firstOrCreate(['slug' => 'view_dashboard'], ['display_name' => 'VD']);
        $role = Role::create(['name' => 'order_staff', 'display_name' => 'Cũ']);
        $role->permissions()->attach($manageOrders->id);

        $res = $this->actingAs($this->userManager())->patchJson("/api/admin/roles/{$role->id}", [
            'display_name' => 'Nhân viên đơn',
            'permissions'  => ['view_dashboard'],
        ])->assertOk();

        $this->assertSame('order_staff', $res->json('data.name'));
        $this->assertSame('Nhân viên đơn', $res->json('data.display_name'));
        $this->assertSame(['view_dashboard'], $res->json('data.permissions'));
    }

    public function test_cannot_update_locked_role(): void
    {
        $role = Role::create(['name' => 'super_admin', 'display_name' => 'Super Admin']);

        $this->actingAs($this->userManager())->patchJson("/api/admin/roles/{$role->id}", [
            'display_name' => 'Hack',
            'permissions'  => [],
        ])->assertStatus(403);
    }

    public function test_deletes_unused_role(): void
    {
        $role = Role::create(['name' => 'temp', 'display_name' => 'Temp']);

        $this->actingAs($this->userManager())->deleteJson("/api/admin/roles/{$role->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.delete']);
    }

    public function test_cannot_delete_role_in_use_returns_409(): void
    {
        $role = Role::create(['name' => 'temp', 'display_name' => 'Temp']);
        $holder = User::factory()->create(['email_verified_at' => now()]);
        $holder->roles()->attach($role->id);

        $this->actingAs($this->userManager())->deleteJson("/api/admin/roles/{$role->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ROLE_IN_USE')
            ->assertJsonPath('error.details.users_count', 1);
    }

    public function test_cannot_delete_locked_role(): void
    {
        $role = Role::create(['name' => 'customer', 'display_name' => 'Customer']);

        $this->actingAs($this->userManager())->deleteJson("/api/admin/roles/{$role->id}")
            ->assertStatus(403);
    }
}
