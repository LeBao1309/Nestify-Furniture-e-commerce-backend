<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Grant the super_admin role to an existing user — the one-time bootstrap for the
 * first admin (the /admin/users UI is read-only, so role assignment happens here).
 *
 * Usage: php artisan user:make-admin you@example.com
 */
class MakeAdminCommand extends Command
{
    protected $signature   = 'user:make-admin {email : Email of the user to promote}';
    protected $description = 'Assign the super_admin role to the user with the given email';

    public function handle(): int
    {
        $email = (string) $this->argument('email');

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("Không tìm thấy người dùng với email: {$email}");

            return self::FAILURE;
        }

        // Ensure the super_admin role exists and carries all permissions
        // (idempotent — safe even if the seeder already ran).
        $role = Role::firstOrCreate(['name' => 'super_admin'], ['display_name' => 'Super Admin']);
        $role->permissions()->sync(Permission::pluck('id'));

        if ($user->roles()->where('name', 'super_admin')->exists()) {
            $this->info("{$email} đã là super_admin.");

            return self::SUCCESS;
        }

        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->info("Đã cấp quyền super_admin cho {$email}.");

        return self::SUCCESS;
    }
}
