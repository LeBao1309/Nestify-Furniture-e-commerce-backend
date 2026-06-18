<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignRolesGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_cannot_strip_super_admin_from_the_last_super_admin(): void
    {
        $admin = $this->makeSuperAdmin(); // the only super_admin
        $staff = Role::create(['name' => 'staff', 'display_name' => 'Staff']);

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$admin->id}/roles", ['role_ids' => [$staff->id]])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertTrue($admin->fresh()->hasRole('super_admin'), 'last super_admin must keep the role');
    }

    public function test_can_change_roles_when_another_super_admin_exists(): void
    {
        $admin = $this->makeSuperAdmin();
        $other = $this->makeSuperAdmin(); // a second super_admin exists
        $staff = Role::create(['name' => 'staff', 'display_name' => 'Staff']);

        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$other->id}/roles", ['role_ids' => [$staff->id]])
            ->assertOk();

        $this->assertFalse($other->fresh()->hasRole('super_admin'));
    }
}
