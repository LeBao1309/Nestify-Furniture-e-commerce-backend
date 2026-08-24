<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\Permission;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = $this->makeSuperAdmin();
        $this->customer = User::factory()->create();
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

    public function test_authorized_account_creates_new_staff_with_server_controlled_role_and_audit(): void
    {
        Notification::fake();
        $role = Role::create(['name' => 'order_staff', 'display_name' => 'Nhân viên đơn hàng']);

        $response = $this->actingAs($this->admin)->postJson('/api/admin/users', [
            'name' => 'Nhân viên mới', 'email' => 'new.staff@example.com', 'role_id' => $role->id,
            'permissions' => ['*'],
        ])->assertCreated()->assertJsonPath('data.roles.0', 'order_staff');

        $createdId = $response->json('data.id');
        $created = User::findOrFail($createdId);
        $this->assertDatabaseHas('user_role', ['user_id' => $createdId, 'role_id' => $role->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.staff_created', 'entity_id' => $createdId, 'user_id' => $this->admin->id]);
        $this->assertDatabaseMissing('role_permission', ['role_id' => $role->id]);
        Notification::assertSentTo($created, ResetPasswordNotification::class);
    }

    public function test_staff_without_manage_users_cannot_create_staff_but_granted_staff_can(): void
    {
        $role = Role::create(['name' => 'order_staff', 'display_name' => 'Nhân viên đơn hàng']);
        $actor = User::factory()->create();
        $actor->roles()->sync([$role->id]);

        $payload = ['name' => 'Mới', 'email' => 'new@example.com', 'role_id' => $role->id];
        $this->actingAs($actor)->postJson('/api/admin/users', $payload)->assertForbidden();

        $permission = Permission::create(['slug' => 'manage_users', 'display_name' => 'Manage users']);
        $role->permissions()->sync([$permission->id]);
        $this->actingAs($actor->fresh())->postJson('/api/admin/users', $payload)->assertCreated();
    }

    public function test_removing_manage_users_revokes_access_on_the_next_request(): void
    {
        $role = Role::create(['name' => 'people_manager', 'display_name' => 'Quản lý nhân viên']);
        $permission = Permission::create(['slug' => 'manage_users', 'display_name' => 'Manage users']);
        $role->permissions()->sync([$permission->id]);
        $actor = User::factory()->create();
        $actor->roles()->sync([$role->id]);

        $this->actingAs($actor)->getJson('/api/admin/users')->assertOk();

        $role->permissions()->detach($permission->id);
        $actor->unsetRelation('roles');

        $this->actingAs($actor)->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_create_staff_rejects_duplicate_email_customer_role_and_public_admin_registration(): void
    {
        $existing = User::factory()->create(['email' => 'used@example.com']);
        $customerRole = Role::create(['name' => 'customer', 'display_name' => 'Customer']);
        $staffRole = Role::create(['name' => 'order_staff', 'display_name' => 'Nhân viên']);

        $this->actingAs($this->admin)->postJson('/api/admin/users', ['name' => 'Duplicate', 'email' => mb_strtoupper($existing->email), 'role_id' => $staffRole->id])->assertUnprocessable();
        $this->actingAs($this->admin)->postJson('/api/admin/users', ['name' => 'Invalid', 'email' => 'invalid-role@example.com', 'role_id' => $customerRole->id])->assertUnprocessable();
        $this->postJson('/api/admin/register', ['name' => 'Public'])->assertNotFound();
    }

    public function test_user_list_includes_role_ids_for_assignment(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'order_staff', 'display_name' => 'Nhân viên xử lý đơn']);
        $user->roles()->sync([$role->id]);

        $this->actingAs($this->admin)
            ->getJson("/api/admin/users?search={$user->email}")
            ->assertOk()
            ->assertJsonPath('data.0.role_ids', [$role->id])
            ->assertJsonPath('data.0.roles', ['order_staff']);
    }

    // ── Staff / customer partitioning ───────────────────────────────────────────

    public function test_type_staff_returns_only_users_with_a_non_customer_role(): void
    {
        $customerRole = Role::create(['name' => 'customer', 'display_name' => 'Customer']);
        $staffRole    = Role::create(['name' => 'order_staff', 'display_name' => 'NV đơn']);

        $staff = User::factory()->create();
        $staff->roles()->sync([$staffRole->id]);
        $plainCustomer = User::factory()->create();
        $plainCustomer->roles()->sync([$customerRole->id]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/admin/users?type=staff')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($staff->id));
        $this->assertTrue($ids->contains($this->admin->id));
        $this->assertFalse($ids->contains($plainCustomer->id));
    }

    public function test_type_customer_returns_only_users_without_a_staff_role(): void
    {
        $customerRole = Role::create(['name' => 'customer', 'display_name' => 'Customer']);
        $staffRole    = Role::create(['name' => 'order_staff', 'display_name' => 'NV đơn']);

        $staff = User::factory()->create();
        $staff->roles()->sync([$staffRole->id]);
        $plainCustomer = User::factory()->create();
        $plainCustomer->roles()->sync([$customerRole->id]);
        $noRoleUser = User::factory()->create();

        $response = $this->actingAs($this->admin)
            ->getJson('/api/admin/users?type=customer')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($plainCustomer->id));
        $this->assertTrue($ids->contains($noRoleUser->id));
        $this->assertFalse($ids->contains($staff->id));
        $this->assertFalse($ids->contains($this->admin->id));
    }

    public function test_search_matches_name_or_email(): void
    {
        User::factory()->create(['name' => 'Nguyen Van Bao', 'email' => 'x@example.com']);
        User::factory()->create(['name' => 'Someone Else', 'email' => 'else@example.com']);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/users?search=Bao')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Nguyen Van Bao');
    }

    // ── Roles catalogue ───────────────────────────────────────────────────────

    public function test_admin_can_list_assignable_roles(): void
    {
        Role::create(['name' => 'order_staff', 'display_name' => 'Nhân viên xử lý đơn']);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/roles')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'display_name']]]);
    }

    public function test_guest_cannot_list_roles(): void
    {
        $this->getJson('/api/admin/roles')->assertUnauthorized();
    }

    public function test_customer_without_permission_cannot_list_roles(): void
    {
        $this->actingAs($this->customer)
            ->getJson('/api/admin/roles')
            ->assertForbidden();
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
