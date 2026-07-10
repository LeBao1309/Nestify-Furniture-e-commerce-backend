<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederPreservesRolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reseed_does_not_overwrite_edited_job_role_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);

        // Admin tinh chỉnh order_staff qua UI: chỉ còn view_dashboard.
        $orderStaff = Role::where('name', 'order_staff')->firstOrFail();
        $orderStaff->permissions()->sync(
            \App\Models\Permission::where('slug', 'view_dashboard')->pluck('id')
        );

        // Deploy chạy lại seeder.
        $this->seed(RolePermissionSeeder::class);

        $slugs = $orderStaff->fresh()->permissions->pluck('slug')->all();
        $this->assertSame(['view_dashboard'], $slugs);
    }

    public function test_first_seed_still_sets_job_role_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $catalog = Role::where('name', 'catalog_staff')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['manage_categories', 'manage_products', 'view_dashboard'],
            $catalog->permissions->pluck('slug')->all()
        );
    }
}
