<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The preset staff roles are a product decision (job-based roles bundling sensible
 * permission sets), so they are pinned by this test: re-running the seeder must keep
 * each role's permission set exactly as designed, and stay idempotent on prod.
 */
class StaffRoleSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<string>> */
    private const EXPECTED = [
        'super_admin' => [
            'manage_categories', 'manage_products', 'manage_orders', 'manage_vouchers',
            'manage_users', 'moderate_reviews', 'view_audit', 'view_health',
            'view_dashboard', 'refund',
        ],
        'admin' => [
            'manage_categories', 'manage_products', 'manage_orders', 'manage_vouchers',
            'moderate_reviews', 'view_health', 'view_dashboard', 'refund',
        ],
        'store_manager' => [
            'manage_categories', 'manage_products', 'manage_orders', 'manage_vouchers',
            'moderate_reviews', 'refund', 'view_dashboard',
        ],
        'order_staff'   => ['manage_orders', 'view_dashboard'],
        'catalog_staff' => ['manage_categories', 'manage_products', 'view_dashboard'],
        'moderator'     => ['moderate_reviews', 'view_dashboard'],
        'customer'      => [],
    ];

    public function test_seeder_creates_preset_roles_with_expected_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);

        foreach (self::EXPECTED as $name => $permissions) {
            $role = Role::where('name', $name)->first();
            $this->assertNotNull($role, "Role {$name} should be seeded");

            $actual = $role->permissions()->pluck('slug')->sort()->values()->all();
            sort($permissions);

            $this->assertSame($permissions, $actual, "Role {$name} permission set mismatch");
        }
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        // No duplicate roles after a re-run (prod-safe).
        $this->assertSame(1, Role::where('name', 'order_staff')->count());
        $this->assertSame(2, Role::where('name', 'order_staff')->first()->permissions()->count());
    }
}
