<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_the_reset_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'jane@gmail.com']);

        $this->postJson('/api/auth/forgot-password', ['email' => 'jane@gmail.com'])
            ->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_the_reset_notification_is_queued(): void
    {
        $this->assertInstanceOf(
            ShouldQueue::class,
            new ResetPasswordNotification('some-token'),
        );
    }

    public function test_reset_notification_renders_the_nestify_mail_shell(): void
    {
        $user = User::factory()->create(['email' => 'jane@gmail.com']);
        $html = (string) (new ResetPasswordNotification('some-token'))->toMail($user)->render();

        $this->assertStringContainsString('Thấy rõ trước khi chọn.', $html);
        $this->assertStringContainsString('Đặt lại mật khẩu', $html);
    }

    public function test_valid_token_resets_the_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['email' => 'jane@gmail.com']);
        $user->createToken('api'); // an existing session that must be revoked
        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'jane@gmail.com',
            'token' => $token,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('new-password-123', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_invalid_token_is_rejected(): void
    {
        User::factory()->create(['email' => 'jane@gmail.com']);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'jane@gmail.com',
            'token' => 'totally-invalid-token',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'RESET_FAILED');
    }
}
