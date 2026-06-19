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
    }
}
