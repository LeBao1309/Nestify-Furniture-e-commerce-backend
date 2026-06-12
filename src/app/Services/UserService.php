<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserService
{
    public function list(?string $search, int $perPage = 20): LengthAwarePaginator
    {
        return User::with('roles')
            ->when($search, fn ($q) => $q->where('email', 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage);
    }

    public function assignRoles(User $user, array $roleIds): User
    {
        Log::info('[User] assignRoles', ['user_id' => $user->id, 'role_ids' => $roleIds]);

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
}
