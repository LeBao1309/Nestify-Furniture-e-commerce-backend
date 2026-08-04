<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function verifyPayload(User $user, ?int $expires = null, ?string $signature = null): array
    {
        $expires ??= now()->addHour()->timestamp;

        return [
            'id' => $user->id,
            'expires' => $expires,
            'signature' => $signature ?? VerifyEmailNotification::signature($user->id, $user->email, $expires),
        ];
    }

    public function test_register_sends_the_verification_notification(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', [
            'name' => 'New User',
            'email' => 'newuser@gmail.com',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
        ])->assertCreated();

        $user = User::where('email', 'newuser@gmail.com')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_the_verification_notification_is_queued(): void
    {
        // Queued so a slow/broken mail provider never blocks the request.
        $this->assertInstanceOf(
            ShouldQueue::class,
            new VerifyEmailNotification,
        );
    }

    public function test_verification_notification_renders_the_nestify_mail_shell(): void
    {
        $user = User::factory()->unverified()->create();
        $html = (string) (new VerifyEmailNotification)->toMail($user)->render();

        $this->assertStringContainsString('Thấy rõ trước khi chọn.', $html);
        $this->assertStringContainsString('Xác thực email', $html);
    }

    public function test_verification_email_has_a_tappable_fallback_link_for_mobile_mail_clients(): void
    {
        $user = User::factory()->unverified()->create();
        $html = (string) (new VerifyEmailNotification)->toMail($user)->render();

        // Regression: on iPhone Mail the styled CTA could be visible but not
        // tappable. Keep a second, plain HTML link with an iOS-sized tap target.
        $this->assertGreaterThanOrEqual(2, substr_count($html, '/verify-email?'));
        $this->assertStringContainsString('<a href=', $html);
        $this->assertStringContainsString('min-height: 44px', $html);
        $this->assertStringNotContainsString(']({{ $actionUrl }})', $html);
    }

    public function test_valid_link_marks_the_user_verified(): void
    {
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/auth/verify-email', $this->verifyPayload($user))
            ->assertOk()
            ->assertJsonPath('data.message', 'Email xác thực thành công.');

        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/auth/verify-email', $this->verifyPayload($user, signature: 'forged'))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'INVALID_LINK');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_a_forged_link_for_a_known_email_cannot_verify(): void
    {
        // The old scheme let anyone who knew the email compute sha1(email); the HMAC
        // scheme must reject a signature built without the app key.
        $user = User::factory()->unverified()->create();
        $expires = now()->addHour()->timestamp;
        $forged = hash_hmac('sha256', $user->id.'|'.$user->email.'|'.$expires, 'not-the-app-key');

        $this->postJson('/api/auth/verify-email', [
            'id' => $user->id, 'expires' => $expires, 'signature' => $forged,
        ])->assertStatus(403)->assertJsonPath('error.code', 'INVALID_LINK');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_an_expired_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $expiredAt = now()->subMinute()->timestamp;

        $this->postJson('/api/auth/verify-email', $this->verifyPayload($user, expires: $expiredAt))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LINK_EXPIRED');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verifying_an_already_verified_user_is_idempotent(): void
    {
        $user = User::factory()->verified()->create(); // factory verifies by default

        $this->postJson('/api/auth/verify-email', $this->verifyPayload($user))->assertOk();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_unverified_user_is_blocked_from_protected_routes(): void
    {
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/cart')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_unverified_user_can_resend_the_verification_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/auth/email/verification-notification')
            ->assertOk();

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_resend_does_nothing_for_an_already_verified_user(): void
    {
        Notification::fake();
        $user = User::factory()->verified()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/auth/email/verification-notification')
            ->assertOk();

        Notification::assertNothingSent();
    }
}
