<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleResourceTest extends TestCase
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

    public function test_index_serializes_permissions_count_and_locked(): void
    {
        $manageOrders = Permission::firstOrCreate(['slug' => 'manage_orders'], ['display_name' => 'Manage Orders']);
        Role::create(['name' => 'super_admin', 'display_name' => 'Super Admin']);
        $staff = Role::create(['name' => 'order_staff', 'display_name' => 'Order Staff']);
        $staff->permissions()->attach($manageOrders->id);
        $holder = User::factory()->create(['email_verified_at' => now()]);
        $holder->roles()->attach($staff->id);

        $data = $this->actingAs($this->userManager())->getJson('/api/admin/roles')
            ->assertOk()
            ->json('data');

        $byName = collect($data)->keyBy('name');
        $this->assertTrue($byName['super_admin']['locked']);
        $this->assertFalse($byName['order_staff']['locked']);
        $this->assertContains('manage_orders', $byName['order_staff']['permissions']);
        $this->assertSame(1, $byName['order_staff']['users_count']);
    }

    public function test_customer_count_includes_legacy_roleless_and_explicit_customer_only_users(): void
    {
        $customer = Role::create(['name' => 'customer', 'display_name' => 'Khách hàng']);
        $staff = Role::create(['name' => 'order_staff', 'display_name' => 'Order Staff']);

        User::factory()->create(); // Legacy customer: no role.
        $explicitCustomer = User::factory()->create();
        $explicitCustomer->roles()->attach($customer->id);
        $staffUser = User::factory()->create();
        $staffUser->roles()->attach($staff->id);
        $mixedUser = User::factory()->create();
        $mixedUser->roles()->attach([$customer->id, $staff->id]);

        $data = $this->actingAs($this->userManager())->getJson('/api/admin/roles')
            ->assertOk()
            ->json('data');

        $byName = collect($data)->keyBy('name');
        $this->assertSame(2, $byName['customer']['users_count']);
        $this->assertSame(2, $byName['order_staff']['users_count']);
    }
}
