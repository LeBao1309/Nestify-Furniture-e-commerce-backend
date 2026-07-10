<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogFilterTest extends TestCase
{
    use RefreshDatabase;

    private function auditor(): User
    {
        $role = Role::create(['name' => 'auditor', 'display_name' => 'Auditor']);
        $perm = Permission::firstOrCreate(['slug' => 'view_audit'], ['display_name' => 'view_audit']);
        $role->permissions()->attach($perm->id);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_filters_audit_logs_by_action(): void
    {
        $user = $this->auditor();
        AuditLog::create(['user_id' => $user->id, 'action' => 'access.denied', 'new_values' => ['permission' => 'refund']]);
        AuditLog::create(['user_id' => $user->id, 'action' => 'role.create', 'new_values' => ['name' => 'x']]);

        $res = $this->actingAs($user)->getJson('/api/admin/audit-logs?action=access.denied')->assertOk();

        $data = $res->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('access.denied', $data[0]['action']);
    }

    public function test_without_action_returns_all_admin_actions(): void
    {
        $user = $this->auditor();
        AuditLog::create(['user_id' => $user->id, 'action' => 'access.denied', 'new_values' => ['permission' => 'refund']]);
        AuditLog::create(['user_id' => $user->id, 'action' => 'role.create', 'new_values' => ['name' => 'x']]);

        $res = $this->actingAs($user)->getJson('/api/admin/audit-logs')->assertOk();

        $this->assertCount(2, $res->json('data'));
    }
}
