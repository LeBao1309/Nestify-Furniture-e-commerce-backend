<?php
namespace Database\Seeders;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['slug' => 'manage_categories',  'display_name' => 'Manage Categories'],
            ['slug' => 'manage_products',    'display_name' => 'Manage Products'],
            ['slug' => 'manage_orders',      'display_name' => 'Manage Orders'],
            ['slug' => 'manage_vouchers',    'display_name' => 'Manage Vouchers'],
            ['slug' => 'manage_users',       'display_name' => 'Manage Users'],
            ['slug' => 'moderate_reviews',   'display_name' => 'Moderate Reviews'],
            ['slug' => 'view_audit',         'display_name' => 'View Audit Logs'],
            ['slug' => 'view_health',        'display_name' => 'View Health Check'],
            ['slug' => 'view_dashboard',     'display_name' => 'View Admin Dashboard'],
            ['slug' => 'refund',             'display_name' => 'Process Refunds'],
        ];

        foreach ($permissions as $p) {
            Permission::firstOrCreate(['slug' => $p['slug']], $p);
        }

        $superAdmin = Role::firstOrCreate(['name' => 'super_admin'], ['display_name' => 'Super Admin']);
        $superAdmin->permissions()->sync(Permission::pluck('id'));

        Role::firstOrCreate(['name' => 'customer'], ['display_name' => 'Customer']);

        // Preset job-based staff roles: each bundles a sensible permission set so an
        // admin assigns roles without reasoning about individual permissions. The
        // permission set is seeded ONLY on first creation (see wasRecentlyCreated
        // below) — after that the admin UI (RBAC SP2) owns each job role's permissions,
        // so re-running the seeder on deploy stays idempotent WITHOUT clobbering edits.
        $staffRoles = [
            'admin' => [
                'display_name' => 'Quản trị viên',
                'permissions'  => [
                    'manage_categories', 'manage_products', 'manage_orders', 'manage_vouchers',
                    'moderate_reviews', 'view_health', 'view_dashboard', 'refund',
                ],
            ],
            'store_manager' => [
                'display_name' => 'Quản lý cửa hàng',
                'permissions'  => [
                    'manage_categories', 'manage_products', 'manage_orders', 'manage_vouchers',
                    'moderate_reviews', 'refund', 'view_dashboard',
                ],
            ],
            'order_staff' => [
                'display_name' => 'Nhân viên xử lý đơn',
                'permissions'  => ['manage_orders', 'view_dashboard'],
            ],
            'catalog_staff' => [
                'display_name' => 'Nhân viên sản phẩm',
                'permissions'  => ['manage_categories', 'manage_products', 'view_dashboard'],
            ],
            'moderator' => [
                'display_name' => 'Kiểm duyệt nội dung',
                'permissions'  => ['moderate_reviews', 'view_dashboard'],
            ],
        ];

        foreach ($staffRoles as $name => $definition) {
            $role = Role::firstOrCreate(['name' => $name], ['display_name' => $definition['display_name']]);

            // Only seed the permission set on first creation. After that the admin UI
            // (SP2) owns each job role's permissions — re-running the seeder on deploy
            // must NOT clobber changes made through the UI.
            if ($role->wasRecentlyCreated) {
                $role->permissions()->sync(Permission::whereIn('slug', $definition['permissions'])->pluck('id'));
            }
        }
    }
}
