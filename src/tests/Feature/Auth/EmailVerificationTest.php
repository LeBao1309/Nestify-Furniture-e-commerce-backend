<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function verifyPayload(User $user, ?string $hash = null): array
    {
        return ['id' => $user->id, 'hash' => $hash ?? sha1($user->email)];
    }

    public function test_register_sends_the_verification_notification(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', [
            'name'                  => 'New User',
            'email'                 => 'newuser@gmail.com',
            'password'              => 'password1234',
            'password_confirmation' => 'password1234',
        ])->assertCreated();

        $user = User::where('email', 'newuser@gmail.com')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_the_verification_notification_is_queued(): void
    {
        // Queued so a slow/broken mail provider never blocks the request.
        $this->assertInstanceOf(
            \Illuminate\Contracts\Queue\ShouldQueue::class,
            new VerifyEmailNotification(),
        );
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

    public function test_invalid_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/auth/verify-email', $this->verifyPayload($user, 'wronghash'))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'INVALID_LINK');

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
