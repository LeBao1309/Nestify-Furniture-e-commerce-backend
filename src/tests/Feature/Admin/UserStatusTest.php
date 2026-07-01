<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = $this->makeSuperAdmin();
        $this->customer = User::factory()->create(['status' => 'active']);
    }

    /** Actor có quyền manage_users nhưng KHÔNG phải super_admin. */
    private function makeUserManager(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $perm = Permission::firstOrCreate(['slug' => 'manage_users'], ['display_name' => 'Manage Users']);
        $role = Role::create(['name' => 'user_manager', 'display_name' => 'User Manager']);
        $role->permissions()->attach($perm->id);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_admin_can_lock_a_customer(): void
    {
        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$this->customer->id}/status", ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.id', $this->customer->id)
            ->assertJsonPath('data.status', 'archived');

        $this->assertDatabaseHas('users', ['id' => $this->customer->id, 'status' => 'archived']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.lock', 'entity_type' => 'user', 'entity_id' => $this->customer->id,
        ]);
    }

    public function test_admin_can_unlock_an_archived_user(): void
    {
        $this->customer->update(['status' => 'archived']);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$this->customer->id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('users', ['id' => $this->customer->id, 'status' => 'active']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.unlock', 'entity_id' => $this->customer->id]);
    }

    public function test_admin_can_lock_a_staff_user(): void
    {
        $staffRole = Role::create(['name' => 'order_staff', 'display_name' => 'NV đơn']);
        $staff = User::factory()->create(['status' => 'active']);
        $staff->roles()->attach($staffRole->id);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$staff->id}/status", ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');
    }

    public function test_locking_revokes_all_tokens(): void
    {
        $this->customer->createToken('nestify-spa');
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$this->customer->id}/status", ['status' => 'archived'])
            ->assertOk();

        $this->assertSame(0, $this->customer->tokens()->count());
    }

    public function test_cannot_change_own_status(): void
    {
        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$this->admin->id}/status", ['status' => 'archived'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'status' => 'active']);
    }

    public function test_cannot_lock_last_active_super_admin(): void
    {
        $manager = $this->makeUserManager();

        $this->actingAs($manager)
            ->patchJson("/api/admin/users/{$this->admin->id}/status", ['status' => 'archived'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'status' => 'active']);
    }

    public function test_can_lock_a_super_admin_when_another_active_one_exists(): void
    {
        $manager     = $this->makeUserManager();
        $secondSuper = $this->makeSuperAdmin();

        $this->actingAs($manager)
            ->patchJson("/api/admin/users/{$secondSuper->id}/status", ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');
    }

    public function test_guest_cannot_change_status(): void
    {
        $this->patchJson("/api/admin/users/{$this->customer->id}/status", ['status' => 'archived'])
            ->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_change_status(): void
    {
        $plain = User::factory()->create();

        $this->actingAs($plain)
            ->patchJson("/api/admin/users/{$this->customer->id}/status", ['status' => 'archived'])
            ->assertForbidden();
    }

    public function test_status_must_be_valid_enum(): void
    {
        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$this->customer->id}/status", ['status' => 'banned'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_status_is_required(): void
    {
        $this->actingAs($this->admin)
            ->patchJson("/api/admin/users/{$this->customer->id}/status", [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_user_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/admin/users/999999/status', ['status' => 'archived'])
            ->assertNotFound();
    }
}
