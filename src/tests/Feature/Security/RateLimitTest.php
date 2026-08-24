<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_endpoint_is_throttled_after_five_attempts(): void
    {
        // Isolate the IP-wide auth bucket from other authentication tests in the
        // same PHP process. RefreshDatabase does not reset the cache-backed limiter.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55']);

        $payload = ['email' => 'attacker@example.com', 'password' => 'wrong-password'];

        // The `auth` limiter allows 5 attempts/min per email+IP. The first five
        // get through to the controller (401 for bad credentials); the sixth is blocked.
        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/auth/login', $payload);
            $this->assertNotSame(429, $response->getStatusCode(), "Attempt {$i} should not be throttled yet");
        }

        $blocked = $this->postJson('/api/auth/login', $payload);

        $blocked->assertStatus(429)
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS');
    }
}
