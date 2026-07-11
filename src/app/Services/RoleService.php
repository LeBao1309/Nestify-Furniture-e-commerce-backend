<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ForbiddenException;
use App\Exceptions\RoleInUseException;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class RoleService
{
    private const LOCKED = ['super_admin', 'customer'];

    public function create(string $name, string $displayName, array $permissionSlugs): Role
    {
        return DB::transaction(function () use ($name, $displayName, $permissionSlugs) {
            $role = Role::create(['name' => $name, 'display_name' => $displayName]);
            $role->permissions()->sync($this->permissionIds($permissionSlugs));

            $this->audit('role.create', $role, [], [
                'name' => $name, 'display_name' => $displayName, 'permissions' => array_values($permissionSlugs),
            ]);

            return $role->load('permissions');
        });
    }

    public function update(Role $role, string $displayName, array $permissionSlugs): Role
    {
        $this->assertMutable($role);

        return DB::transaction(function () use ($role, $displayName, $permissionSlugs) {
            $old = ['display_name' => $role->display_name, 'permissions' => $role->permissions->pluck('slug')->all()];

            $role->update(['display_name' => $displayName]);
            $role->permissions()->sync($this->permissionIds($permissionSlugs));

            $this->audit('role.update', $role, $old, [
                'display_name' => $displayName, 'permissions' => array_values($permissionSlugs),
            ]);

            return $role->fresh()->load('permissions');
        });
    }

    public function delete(Role $role): void
    {
        $this->assertMutable($role);

        $count = $role->users()->count();
        if ($count > 0) {
            throw new RoleInUseException($count);
        }

        DB::transaction(function () use ($role) {
            $this->audit('role.delete', $role, ['name' => $role->name], []);
            $role->delete();
        });
    }

    private function assertMutable(Role $role): void
    {
        if (in_array($role->name, self::LOCKED, true)) {
            throw new ForbiddenException('Không thể sửa hoặc xoá vai trò hệ thống.');
        }
    }

    private function permissionIds(array $slugs): array
    {
        return Permission::whereIn('slug', $slugs)->pluck('id')->all();
    }

    private function audit(string $action, Role $role, array $old, array $new): void
    {
        AuditLog::create([
            'user_id'     => auth()->id(),
            'action'      => $action,
            'entity_type' => 'role',
            'entity_id'   => $role->id,
            'old_values'  => $old,
            'new_values'  => $new,
            'ip_address'  => request()->ip(),
        ]);
    }
}
