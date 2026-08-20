<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_registers_a_user_and_returns_a_token(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/auth/register', [
            'name'                  => 'New User',
            'email'                 => 'newuser@gmail.com',
            'password'              => 'password1234',
            'password_confirmation' => 'password1234',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'email']]])
            ->assertJsonPath('data.user.roles', ['customer']);

        $this->assertDatabaseHas('users', ['email' => 'newuser@gmail.com']);

        // Regression: the verification notification must actually be sendable
        // (User must use the MustVerifyEmail trait — otherwise this 500s).
        $user = User::where('email', 'newuser@gmail.com')->firstOrFail();
        $this->assertTrue($user->hasRole('customer'));
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_registration_still_succeeds_when_sending_the_email_fails(): void
    {
        // Simulate a broken notification channel (notify() resolves the Dispatcher
        // contract from the container). Registration must NOT 500.
        $this->app->bind(
            \Illuminate\Contracts\Notifications\Dispatcher::class,
            fn () => new class implements \Illuminate\Contracts\Notifications\Dispatcher {
                public function send($notifiables, $notification): void
                {
                    throw new \RuntimeException('SMTP down');
                }

                public function sendNow($notifiables, $notification, ?array $channels = null): void
                {
                    throw new \RuntimeException('SMTP down');
                }
            }
        );

        $response = $this->postJson('/api/auth/register', [
            'name'                  => 'Resilient User',
            'email'                 => 'resilient@gmail.com',
            'password'              => 'password1234',
            'password_confirmation' => 'password1234',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'resilient@gmail.com']);
    }
}
