<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ForbiddenException;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserService
{
    /**
     * Paginated user list for the admin back-office.
     *
     * @param  string|null  $type  'staff' (has any non-customer role) | 'customer'
     *                             (only the customer role, or no role) | null (everyone)
     * @param  string|null  $role  optional role name to narrow to (e.g. 'order_staff')
     */
    public function list(
        ?string $search,
        ?string $type = null,
        ?string $role = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        return User::with('roles')
            ->when($search, fn ($q) => $q->where(fn ($w) => $w
                ->where('email', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")))
            ->when($type === 'staff', fn ($q) => $q
                ->whereHas('roles', fn ($r) => $r->where('name', '!=', 'customer')))
            ->when($type === 'customer', fn ($q) => $q
                ->whereDoesntHave('roles', fn ($r) => $r->where('name', '!=', 'customer')))
            ->when($role, fn ($q) => $q
                ->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->latest()
            ->paginate($perPage);
    }

    public function assignRoles(User $user, array $roleIds): User
    {
        Log::info('[User] assignRoles', ['user_id' => $user->id, 'role_ids' => $roleIds]);

        $this->guardLastSuperAdmin($user, $roleIds);

        return DB::transaction(function () use ($user, $roleIds) {
            $oldRoleIds = $user->roles()->pluck('roles.id')->all();

            $user->roles()->sync($roleIds);

            AuditLog::create([
                'user_id'     => auth()->id(),
                'action'      => 'user.assign_roles',
                'entity_type' => 'user',
                'entity_id'   => $user->id,
                'old_values'  => ['role_ids' => $oldRoleIds],
                'new_values'  => ['role_ids' => $roleIds],
                'ip_address'  => request()->ip(),
            ]);

            return $user->fresh()->load('roles');
        });
    }

    /**
     * Prevent removing the super_admin role from the only remaining super_admin —
     * otherwise an admin can lock everyone out of the admin panel.
     *
     * @throws ForbiddenException
     */
    private function guardLastSuperAdmin(User $user, array $roleIds): void
    {
        $superAdmin = Role::where('name', 'super_admin')->first();
        if (! $superAdmin) {
            return;
        }

        $targetIsSuperAdmin = $user->roles()->where('roles.id', $superAdmin->id)->exists();
        $willRemainSuperAdmin = in_array($superAdmin->id, array_map('intval', $roleIds), true);

        if ($targetIsSuperAdmin && ! $willRemainSuperAdmin) {
            $otherSuperAdmins = $superAdmin->users()->where('users.id', '!=', $user->id)->count();

            if ($otherSuperAdmins === 0) {
                throw new ForbiddenException('Không thể gỡ quyền super_admin của người dùng cuối cùng.');
            }
        }
    }
}
