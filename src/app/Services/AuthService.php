<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\LoginDTO;
use App\DTOs\RegisterDTO;
use App\Enums\UserStatus;
use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\AccountArchivedException;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class AuthService
{
    private const TOKEN_TTL_DAYS = 30;
    private const TOKEN_NAME = 'api';

    public function register(RegisterDto $registerDto): array
    {
        $result = DB::transaction(function () use($registerDto): array {
            $user = User::create([
                'name' => $registerDto->name,
                'email' => $registerDto->email,
                'password' => Hash::make($registerDto->password),
            ]);

            // New accounts use the explicit system marker. Legacy shoppers with
            // no roles remain valid customers through User::isStaff(), so this
            // rollout is backward-compatible and requires no production backfill.
            $customerRole = Role::firstOrCreate(
                ['name' => 'customer'],
                ['display_name' => 'Customer'],
            );
            $user->roles()->syncWithoutDetaching([$customerRole->id]);

            $token = $user->createToken(
                self::TOKEN_NAME,
                [],
                now()->addDays(self::TOKEN_TTL_DAYS)
            )->plainTextToken;

            return ['user' => $user, 'token' => $token];
        });

        // Sending the verification email must never block registration: the
        // account is already created/committed above. If mail delivery fails
        // (misconfigured SMTP, provider down, ...) log it and return success.
        try {
            $result['user']->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::warning('Failed to send verification email after registration', [
                'user_id' => $result['user']->id,
                'error'   => $e->getMessage(),
            ]);
        }

        return $result;
    }

    public function login(LoginDto $loginDto, string $intent = 'customer'): array
    {
        $user = User::where('email', $loginDto->email)->first();

        $passwordValid = Hash::check(
            $loginDto->password,
            $user->password ?? Hash::make('dummy_timing_guard')
        );

        if ( !$user || !$passwordValid) {
            throw new InvalidCredentialsException();
        }

        // Login intent is an authentication boundary, not a replacement for RBAC.
        // Admin APIs still evaluate current permissions on every request.
        if (($intent === 'customer' && $user->isStaff()) || ($intent === 'staff' && ! $user->isStaff())) {
            throw new InvalidCredentialsException();
        }

        if ($user->status === UserStatus::Archived) {
            throw new AccountArchivedException();
        }

        $user->tokens()->where('name', self::TOKEN_NAME)->delete();

        $token = $user->createToken(
            self::TOKEN_NAME,
            [],
            now()->addDays(self::TOKEN_TTL_DAYS)
        )->plainTextToken;

        return ['user' => $user, 'token' => $token];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }

    /**
     * Update the authenticated user's profile. Name is always updated; password is
     * changed only when a new one is supplied (current password already verified by
     * the FormRequest's `current_password` rule).
     *
     * @param  array{name: string, password?: string|null}  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        $user->name = $data['name'];

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        Log::info('[Auth] profile updated', ['user_id' => $user->id, 'password_changed' => ! empty($data['password'])]);

        return $user;
    }
}
