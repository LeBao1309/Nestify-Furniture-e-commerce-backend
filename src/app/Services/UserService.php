<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserStatus;
use App\Exceptions\ForbiddenException;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class UserService
{
    /** @return array{user: User, invitation_sent: bool} */
    public function createStaff(string $name, string $email, int $roleId, User $actor): array
    {
        $role = Role::query()->whereKey($roleId)->where('name', '!=', 'customer')->firstOrFail();

        $user = DB::transaction(function () use ($name, $email, $role, $actor): User {
            // The random secret is never returned or stored as plaintext. The invited
            // employee establishes their own password through the existing reset flow.
            $user = User::create([
                'name' => $name,
                'email' => mb_strtolower(trim($email)),
                'password' => Hash::make(Str::random(64)),
            ]);
            $user->roles()->sync([$role->id]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'user.staff_created',
                'entity_type' => 'user',
                'entity_id' => $user->id,
                'old_values' => [],
                'new_values' => ['role_id' => $role->id, 'role' => $role->name],
                'ip_address' => request()->ip(),
            ]);

            return $user->load('roles.permissions');
        }, 3);

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        return ['user' => $user, 'invitation_sent' => $status === Password::RESET_LINK_SENT];
    }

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
     * Khóa (archived) / mở-khóa (active) một tài khoản.
     * Khóa: thu hồi toàn bộ token để phiên đang đăng nhập chết ngay.
     *
     * @throws ForbiddenException
     */
    public function setStatus(User $user, UserStatus $status): User
    {
        Log::info('[User] setStatus', ['user_id' => $user->id, 'status' => $status->value]);

        if (auth()->id() === $user->id) {
            throw new ForbiddenException('Không thể thay đổi trạng thái tài khoản của chính bạn.');
        }

        $this->guardLastSuperAdminStatus($user, $status);

        return DB::transaction(function () use ($user, $status) {
            $old = $user->status;

            $user->status = $status;
            $user->save();

            if ($status === UserStatus::Archived) {
                $user->tokens()->delete();
            }

            AuditLog::create([
                'user_id'     => auth()->id(),
                'action'      => $status === UserStatus::Archived ? 'user.lock' : 'user.unlock',
                'entity_type' => 'user',
                'entity_id'   => $user->id,
                'old_values'  => ['status' => $old->value],
                'new_values'  => ['status' => $status->value],
                'ip_address'  => request()->ip(),
            ]);

            return $user->fresh()->load('roles');
        });
    }

    /**
     * Chặn khóa super_admin active cuối cùng — nếu không sẽ không còn ai quản trị.
     *
     * @throws ForbiddenException
     */
    private function guardLastSuperAdminStatus(User $user, UserStatus $status): void
    {
        if ($status !== UserStatus::Archived) {
            return;
        }

        $superAdmin = Role::where('name', 'super_admin')->first();
        if (! $superAdmin) {
            return;
        }

        $targetIsSuperAdmin = $user->roles()->where('roles.id', $superAdmin->id)->exists();
        if (! $targetIsSuperAdmin) {
            return;
        }

        $otherActiveSuperAdmins = $superAdmin->users()
            ->where('users.id', '!=', $user->id)
            ->where('users.status', UserStatus::Active)
            ->count();

        if ($otherActiveSuperAdmins === 0) {
            throw new ForbiddenException('Không thể khóa super admin cuối cùng còn hoạt động.');
        }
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
