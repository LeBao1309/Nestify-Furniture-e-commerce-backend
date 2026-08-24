<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_and_admin_use_admin_login_while_customer_is_rejected(): void
    {
        $staffRole = Role::create(['name' => 'order_staff', 'display_name' => 'Nhân viên đơn hàng']);
        $staff = User::factory()->create(['email' => 'staff@example.com', 'password' => 'secret-password']);
        $staff->roles()->sync([$staffRole->id]);
        $admin = $this->makeSuperAdmin(User::factory()->create(['email' => 'admin@example.com', 'password' => 'secret-password']));
        $customer = User::factory()->create(['email' => 'customer@example.com', 'password' => 'secret-password']);

        foreach ([$staff, $admin] as $allowed) {
            $this->postJson('/api/auth/admin/login', ['email' => $allowed->email, 'password' => 'secret-password'])
                ->assertOk()->assertJsonPath('data.user.id', $allowed->id);
        }

        $this->postJson('/api/auth/admin/login', ['email' => $customer->email, 'password' => 'secret-password'])
            ->assertUnauthorized()->assertJsonPath('error.message', 'Email, mật khẩu hoặc quyền truy cập không hợp lệ.');
        $this->postJson('/api/auth/admin/login', ['email' => $staff->email, 'password' => 'wrong-password'])
            ->assertUnauthorized()->assertJsonPath('error.message', 'Email, mật khẩu hoặc quyền truy cập không hợp lệ.');
        $this->postJson('/api/auth/login', ['email' => $staff->email, 'password' => 'secret-password'])
            ->assertUnauthorized();
    }

    public function test_login_returns_a_token_and_the_user(): void
    {
        $user = User::factory()->verified()->create(['email' => 'jane@gmail.com']);

        $this->postJson('/api/auth/login', [
            'email'    => 'jane@gmail.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'email']]]);
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        User::factory()->verified()->create(['email' => 'jane@gmail.com']);

        $this->postJson('/api/auth/login', [
            'email'    => 'jane@gmail.com',
            'password' => 'wrong-password',
        ])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_login_for_archived_account_returns_403(): void
    {
        User::factory()->verified()->create([
            'email'  => 'archived@gmail.com',
            'status' => UserStatus::Archived,
        ]);

        $this->postJson('/api/auth/login', [
            'email'    => 'archived@gmail.com',
            'password' => 'password',
        ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }

    public function test_me_returns_the_authenticated_user(): void
    {
        $user = User::factory()->verified()->create(['email' => 'jane@gmail.com']);
        Sanctum::actingAs($user);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'jane@gmail.com');
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user  = User::factory()->verified()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->assertSame(0, $user->fresh()->tokens()->count());
    }
}
