<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessDeniedAuditTest extends TestCase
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

    public function test_denied_request_is_logged_and_still_returns_403(): void
    {
        $auditor = $this->userWithRole('auditor', ['view_audit']); // thiếu manage_products

        $this->actingAs($auditor)->getJson('/api/admin/products')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $log = AuditLog::where('action', 'access.denied')->first();

        $this->assertNotNull($log, 'Phải ghi 1 bản ghi access.denied');
        $this->assertSame($auditor->id, $log->user_id);
        $this->assertSame('manage_products', $log->new_values['permission']);
        $this->assertSame('GET', $log->new_values['method']);
        $this->assertStringContainsString('admin/products', $log->new_values['path']);
    }

    public function test_authorized_request_creates_no_denial_log(): void
    {
        $auditor = $this->userWithRole('auditor', ['view_audit']);

        $this->actingAs($auditor)->getJson('/api/admin/audit-logs')->assertOk();

        $this->assertSame(0, AuditLog::where('action', 'access.denied')->count());
    }

    public function test_unauthenticated_request_creates_no_denial_log(): void
    {
        $this->getJson('/api/admin/products')->assertStatus(401);

        $this->assertSame(0, AuditLog::where('action', 'access.denied')->count());
    }
}
